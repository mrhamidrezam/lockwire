<?php

declare(strict_types=1);

namespace LockWire\Solver;

/**
 * Structured explanation of why a package could not be satisfied during resolution.
 */
final class ConflictReason
{
    /**
     * @param list<string> $causes
     */
    public function __construct(
        public private(set) string $package,
        public private(set) string $summary,
        public private(set) array $causes = [],
    ) {
    }

    public function format(): string
    {
        $lines = ["Conflict on '{$this->package}': {$this->summary}"];
        foreach ($this->causes as $cause) {
            $lines[] = "  - {$cause}";
        }
        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'package' => $this->package,
            'summary' => $this->summary,
            'causes' => $this->causes,
        ];
    }
}
