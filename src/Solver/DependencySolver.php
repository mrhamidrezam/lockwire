<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\Constraint\ConstraintParser;
use LockWire\Constraint\ConstraintSet;
use LockWire\Exceptions\SolverLimitException;
use LockWire\SemVer\Stability;

/**
 * Backtracking SAT-style dependency resolver with:
 *   - Interval intersection propagation
 *   - Minimum Remaining Values (MRV) variable ordering
 *   - Highest / Lowest preference strategies
 *   - Mutual conflict rules & safe circular dependency handling
 *   - Human-readable conflict trace collection
 */
final class DependencySolver
{
    /** @var array<string, ConflictReason> */
    private array $recordedConflicts = [];

    public function __construct(
        private PackageRegistry $registry,
        private SolverOptions $options = new SolverOptions(),
    ) {
    }

    /**
     * @param array<string, string|ConstraintSet> $rootRequirements
     */
    public function resolve(array $rootRequirements): ResolutionResult
    {
        $startNs = hrtime(true);
        $metrics = new SolverMetrics();
        $this->recordedConflicts = [];

        /** @var array<string, list<RequirementEdge>> $activeEdges */
        $activeEdges = [];
        /** @var array<string, string> $rawRoot */
        $rawRoot = [];

        foreach ($rootRequirements as $pkg => $constraint) {
            if ($constraint instanceof ConstraintSet) {
                $set = $constraint;
                $raw = $constraint->canonical;
            } else {
                $set = ConstraintParser::parse($constraint);
                $raw = trim($constraint);
            }

            $rawRoot[$pkg] = $raw;
            $activeEdges[$pkg] = [new RequirementEdge('root', $pkg, $set, $raw)];
        }

        $solution = $this->search([], $activeEdges, $metrics);
        $elapsedMs = (hrtime(true) - $startNs) / 1_000_000.0;
        $metrics->finish($elapsedMs);

        if ($solution !== null) {
            return ResolutionResult::success($solution, $rawRoot, $metrics);
        }

        $conflicts = array_slice(
            array_values($this->recordedConflicts),
            0,
            $this->options->maxConflictTraces,
        );

        return ResolutionResult::failure($rawRoot, $conflicts, $metrics);
    }

    /**
     * @param array<string, PackageRelease> $assigned
     * @param array<string, list<RequirementEdge>> $activeEdges
     * @return array<string, PackageRelease>|null
     */
    private function search(array $assigned, array $activeEdges, SolverMetrics $metrics): ?array
    {
        $metrics->incrementStates();

        // Collect all unassigned packages that have at least one active requirement
        $unassigned = [];
        foreach ($activeEdges as $pkg => $edges) {
            if (!isset($assigned[$pkg])) {
                $unassigned[$pkg] = $edges;
            }
        }

        if ($unassigned === []) {
            return $assigned;
        }

        // Forward-check all unassigned packages & select the most constrained variable (MRV)
        $bestPkg = null;
        /** @var list<PackageRelease> $bestCandidates */
        $bestCandidates = [];
        $bestCount = PHP_INT_MAX;

        foreach ($unassigned as $pkg => $edges) {
            [$candidates, $failure] = $this->computeCandidates($pkg, $edges, $assigned);

            if ($candidates === []) {
                if ($failure !== null) {
                    $this->recordConflict($failure);
                }
                return null;
            }

            $count = count($candidates);
            if ($count < $bestCount) {
                $bestCount = $count;
                $bestPkg = $pkg;
                $bestCandidates = $candidates;

                if ($bestCount === 1) {
                    break;
                }
            }
        }

        assert($bestPkg !== null);

        foreach ($bestCandidates as $candidate) {
            // Validate candidate's dependencies & conflicts against already-assigned packages
            $compatError = $this->checkCompatibilityWithAssigned($candidate, $assigned);
            if ($compatError !== null) {
                $this->recordConflict($compatError);
                continue;
            }

            // Extend assignment and active constraint edges
            $nextAssigned = $assigned;
            $nextAssigned[$bestPkg] = $candidate;

            $nextEdges = $activeEdges;
            foreach ($candidate->dependencies as $depName => $depConstraint) {
                $nextEdges[$depName] ??= [];
                $nextEdges[$depName][] = new RequirementEdge(
                    $candidate->identifier,
                    $depName,
                    $depConstraint,
                    $candidate->rawDependencies[$depName],
                );
            }

            $result = $this->search($nextAssigned, $nextEdges, $metrics);
            if ($result !== null) {
                return $result;
            }

            $metrics->incrementBacktracks();
            if ($metrics->backtracks > $this->options->maxBacktracks) {
                throw new SolverLimitException(
                    "Dependency resolution exceeded maximum backtrack limit ({$this->options->maxBacktracks})."
                );
            }
        }

        return null;
    }

    /**
     * @param list<RequirementEdge> $edges
     * @param array<string, PackageRelease> $assigned
     * @return array{0: list<PackageRelease>, 1: ?ConflictReason}
     */
    private function computeCandidates(string $pkg, array $edges, array $assigned): array
    {
        if (!$this->registry->has($pkg)) {
            return [
                [],
                new ConflictReason(
                    $pkg,
                    "Package '{$pkg}' does not exist in the registry.",
                    array_map(static fn(RequirementEdge $e): string => $e->describe(), $edges),
                ),
            ];
        }

        // Compute combined intersection of all active constraints on $pkg
        $combined = ConstraintSet::any();
        foreach ($edges as $edge) {
            $combined = $combined->intersect($edge->constraint);
        }

        if ($combined->isEmpty) {
            return [
                [],
                new ConflictReason(
                    $pkg,
                    'Incompatible version constraints have an empty intersection.',
                    array_map(static fn(RequirementEdge $e): string => $e->describe(), $edges),
                ),
            ];
        }

        $allowPre = $this->options->minimumStability !== Stability::Stable;
        $releases = $this->registry->getReleases($pkg, $this->options->strategy);

        $candidates = [];
        $conflictBlocks = [];

        foreach ($releases as $release) {
            if (!$this->options->allowDeprecated && $release->deprecated) {
                continue;
            }

            // Respect minimum stability unless every active edge explicitly allows this pre-release
            $matchesAll = array_all(
                $edges,
                static fn(RequirementEdge $e): bool => $e->constraint->matches($release->version, $allowPre),
            );
            if (!$matchesAll) {
                continue;
            }

            if ($release->version->isPreRelease
                && !$release->version->stability->isAtLeast($this->options->minimumStability)
            ) {
                // Still allow if at least one active edge explicitly opted into this exact pre-release core
                $explicitlyRequested = array_any(
                    $edges,
                    static fn(RequirementEdge $e): bool => $e->constraint->matches($release->version, false),
                );
                if (!$explicitlyRequested) {
                    continue;
                }
            }

            // Check if any already-assigned package declares a conflict with this candidate
            $blocker = $this->findConflictBlocker($release, $assigned);
            if ($blocker !== null) {
                $conflictBlocks[] = $blocker;
                continue;
            }

            $candidates[] = $release;
        }

        if ($candidates === []) {
            $available = implode(', ', array_map(
                static fn(PackageRelease $r): string => $r->version->normalized,
                $releases,
            ));

            $causes = array_map(static fn(RequirementEdge $e): string => $e->describe(), $edges);
            foreach ($conflictBlocks as $block) {
                $causes[] = $block;
            }
            $causes[] = "Effective range: {$combined->canonical}";
            $causes[] = "Available versions: [{$available}]";

            return [
                [],
                new ConflictReason(
                    $pkg,
                    'No available release satisfies all active constraints.',
                    $causes,
                ),
            ];
        }

        return [$candidates, null];
    }

    /**
     * Verifies a candidate release against every package already assigned in the current search branch.
     *
     * @param array<string, PackageRelease> $assigned
     */
    private function checkCompatibilityWithAssigned(PackageRelease $candidate, array $assigned): ?ConflictReason
    {
        $allowPre = $this->options->minimumStability !== Stability::Stable;
        $withSelf = $assigned;
        $withSelf[$candidate->name] = $candidate;

        foreach ($candidate->dependencies as $depName => $depConstraint) {
            if (!isset($withSelf[$depName])) {
                continue;
            }

            $chosen = $withSelf[$depName];
            if (!$depConstraint->matches($chosen->version, $allowPre)) {
                $raw = $candidate->rawDependencies[$depName];
                return new ConflictReason(
                    $depName,
                    "{$candidate->identifier} requires {$depName} ({$raw}), incompatible with {$chosen->identifier}.",
                    [
                        "{$candidate->identifier} requires {$depName} ({$raw})",
                        "Already selected: {$chosen->identifier}",
                    ],
                );
            }
        }

        foreach ($candidate->conflicts as $conflictPkg => $conflictRange) {
            if (!isset($withSelf[$conflictPkg])) {
                continue;
            }

            $chosen = $withSelf[$conflictPkg];
            if ($conflictRange->matches($chosen->version, true)) {
                $raw = $candidate->rawConflicts[$conflictPkg];
                return new ConflictReason(
                    $conflictPkg,
                    "{$candidate->identifier} conflicts with {$conflictPkg} ({$raw}), matched by {$chosen->identifier}.",
                    [
                        "{$candidate->identifier} declares conflict with {$conflictPkg} ({$raw})",
                        "Already selected: {$chosen->identifier}",
                    ],
                );
            }
        }

        return null;
    }

    /**
     * @param array<string, PackageRelease> $assigned
     */
    private function findConflictBlocker(PackageRelease $candidate, array $assigned): ?string
    {
        foreach ($assigned as $existing) {
            if (!isset($existing->conflicts[$candidate->name])) {
                continue;
            }

            $conflictRange = $existing->conflicts[$candidate->name];
            if ($conflictRange->matches($candidate->version, true)) {
                $raw = $existing->rawConflicts[$candidate->name];
                return "{$existing->identifier} conflicts with {$candidate->name} ({$raw}), excluding {$candidate->identifier}";
            }
        }

        return null;
    }

    private function recordConflict(ConflictReason $reason): void
    {
        $key = $reason->package . '|' . $reason->summary . '|' . implode('|', $reason->causes);
        $this->recordedConflicts[$key] = $reason;
    }
}
