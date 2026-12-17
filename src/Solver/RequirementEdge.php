<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\Constraint\ConstraintSet;

/**
 * Tracks a single dependency edge: "$requester requires $target satisfying $constraint".
 */
final class RequirementEdge
{
    public function __construct(
        public private(set) string $requester,
        public private(set) string $target,
        public private(set) ConstraintSet $constraint,
        public private(set) string $rawConstraint,
    ) {
    }

    public function describe(): string
    {
        return "{$this->requester} requires {$this->target} ({$this->rawConstraint})";
    }
}
