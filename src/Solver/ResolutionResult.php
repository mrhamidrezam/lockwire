<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\SemVer\Version;

/**
 * Outcome of DependencySolver::resolve(), carrying either a locked package map or conflict traces.
 */
final class ResolutionResult
{
    public bool $isSuccess {
        get => $this->solved;
    }

    public bool $hasConflicts {
        get => !$this->solved;
    }

    public int $packageCount {
        get => count($this->packages);
    }

    /** @var array<string, Version> */
    public array $versions {
        get {
            $map = [];
            foreach ($this->packages as $name => $release) {
                $map[$name] = $release->version;
            }
            return $map;
        }
    }

    /**
     * @param array<string, PackageRelease> $packages
     * @param array<string, string> $rootRequirements
     * @param list<ConflictReason> $conflicts
     */
    private function __construct(
        private bool $solved,
        public private(set) array $packages,
        public private(set) array $rootRequirements,
        public private(set) array $conflicts,
        public private(set) SolverMetrics $metrics,
    ) {
    }

    /**
     * @param array<string, PackageRelease> $packages
     * @param array<string, string> $rootRequirements
     */
    public static function success(
        array $packages,
        array $rootRequirements,
        SolverMetrics $metrics,
    ): self {
        ksort($packages);
        return new self(true, $packages, $rootRequirements, [], $metrics);
    }

    /**
     * @param array<string, string> $rootRequirements
     * @param list<ConflictReason> $conflicts
     */
    public static function failure(
        array $rootRequirements,
        array $conflicts,
        SolverMetrics $metrics,
    ): self {
        return new self(false, [], $rootRequirements, $conflicts, $metrics);
    }

    public function versionOf(string $package): ?Version
    {
        return $this->packages[$package]->version ?? null;
    }

    /**
     * Exports a deterministic lockfile array mapping package name => normalized SemVer string.
     *
     * @return array<string, string>
     */
    public function toLockMap(): array
    {
        $map = [];
        foreach ($this->packages as $name => $release) {
            $map[$name] = $release->version->normalized;
        }
        ksort($map);
        return $map;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'solved' => $this->solved,
            'packages' => $this->toLockMap(),
            'conflicts' => array_map(
                static fn(ConflictReason $c): array => $c->toArray(),
                $this->conflicts,
            ),
            'metrics' => $this->metrics->toArray(),
        ];
    }

    public function formatConflicts(): string
    {
        if ($this->conflicts === []) {
            return 'No conflicts.';
        }

        return implode("\n\n", array_map(
            static fn(ConflictReason $c): string => $c->format(),
            $this->conflicts,
        ));
    }
}
