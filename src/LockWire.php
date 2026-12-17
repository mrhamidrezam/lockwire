<?php

declare(strict_types=1);

namespace LockWire;

use LockWire\Constraint\ConstraintParser;
use LockWire\Constraint\ConstraintSet;
use LockWire\Diff\LockDiff;
use LockWire\Exporters\MermaidExporter;
use LockWire\Exporters\TreeExporter;
use LockWire\SemVer\Version;
use LockWire\Solver\DependencySolver;
use LockWire\Solver\PackageRegistry;
use LockWire\Solver\ResolutionResult;
use LockWire\Solver\SolverOptions;

/**
 * Facade entry point for LockWire: SemVer 2.0.0, Constraint Interval Algebra,
 * Backtracking Dependency Resolution, Lockfile Diffing, and Visual Exporters.
 */
final class LockWire
{
    public const string VERSION = '0.1.0';

    public static function version(string $version): Version
    {
        return Version::parse($version);
    }

    public static function constraint(string $expression): ConstraintSet
    {
        return ConstraintParser::parse($expression);
    }

    public static function satisfies(
        string|Version $version,
        string|ConstraintSet $constraint,
        bool $allowPreRelease = false,
    ): bool {
        $v = is_string($version) ? Version::parse($version) : $version;
        $c = is_string($constraint) ? ConstraintParser::parse($constraint) : $constraint;
        return $c->matches($v, $allowPreRelease);
    }

    /**
     * @param array<string, string|ConstraintSet> $requirements
     */
    public static function resolve(
        PackageRegistry $registry,
        array $requirements,
        ?SolverOptions $options = null,
    ): ResolutionResult {
        $solver = new DependencySolver($registry, $options ?? new SolverOptions());
        return $solver->resolve($requirements);
    }

    /**
     * @param array<string, string|Version>|ResolutionResult $before
     * @param array<string, string|Version>|ResolutionResult $after
     */
    public static function diff(array|ResolutionResult $before, array|ResolutionResult $after): LockDiff
    {
        return LockDiff::compare($before, $after);
    }

    public static function toTree(ResolutionResult $result, string $rootLabel = 'root'): string
    {
        return TreeExporter::export($result, $rootLabel);
    }

    public static function toMermaid(ResolutionResult $result, string $direction = 'TD'): string
    {
        return MermaidExporter::exportResolution($result, $direction);
    }
}
