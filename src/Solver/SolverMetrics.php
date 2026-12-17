<?php

declare(strict_types=1);

namespace LockWire\Solver;

/**
 * Telemetry captured during dependency resolution.
 */
final class SolverMetrics
{
    public function __construct(
        public private(set) int $statesVisited = 0,
        public private(set) int $backtracks = 0,
        public private(set) float $elapsedMs = 0.0,
    ) {
    }

    public function incrementStates(): void
    {
        $this->statesVisited++;
    }

    public function incrementBacktracks(): void
    {
        $this->backtracks++;
    }

    public function finish(float $elapsedMs): void
    {
        $this->elapsedMs = round($elapsedMs, 3);
    }

    /** @return array{statesVisited: int, backtracks: int, elapsedMs: float} */
    public function toArray(): array
    {
        return [
            'statesVisited' => $this->statesVisited,
            'backtracks' => $this->backtracks,
            'elapsedMs' => $this->elapsedMs,
        ];
    }
}
