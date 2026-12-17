<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\Exceptions\LockWireException;
use LockWire\SemVer\Stability;

/**
 * Configuration for DependencySolver, using PHP 8.4 validating property hooks.
 */
final class SolverOptions
{
    public int $maxBacktracks = 10_000 {
        set {
            if ($value < 1) {
                throw new LockWireException('maxBacktracks must be at least 1.');
            }
            $this->maxBacktracks = $value;
        }
    }

    public int $maxConflictTraces = 8 {
        set {
            if ($value < 1) {
                throw new LockWireException('maxConflictTraces must be at least 1.');
            }
            $this->maxConflictTraces = $value;
        }
    }

    public function __construct(
        public ResolutionStrategy $strategy = ResolutionStrategy::Highest,
        public Stability $minimumStability = Stability::Stable,
        public bool $allowDeprecated = true,
        int $maxBacktracks = 10_000,
        int $maxConflictTraces = 8,
    ) {
        $this->maxBacktracks = $maxBacktracks;
        $this->maxConflictTraces = $maxConflictTraces;
    }
}
