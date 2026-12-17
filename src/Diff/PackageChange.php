<?php

declare(strict_types=1);

namespace LockWire\Diff;

use LockWire\SemVer\Version;

/**
 * Single package transition between two lockfile snapshots.
 */
final class PackageChange
{
    public bool $isBreaking {
        get => $this->type->isBreaking()
            || ($this->type === ChangeType::MinorUpgrade
                && $this->from !== null
                && $this->from->major === 0);
    }

    public function __construct(
        public private(set) string $package,
        public private(set) ChangeType $type,
        public private(set) ?Version $from,
        public private(set) ?Version $to,
    ) {
    }

    public function format(): string
    {
        $sym = str_pad($this->type->symbol(), 2, ' ');
        return match ($this->type) {
            ChangeType::Added => "{$sym} {$this->package}: (none) -> {$this->to?->normalized} [added]",
            ChangeType::Removed => "{$sym} {$this->package}: {$this->from?->normalized} -> (removed) [removed]",
            ChangeType::Unchanged => "{$sym} {$this->package}: {$this->from?->normalized} [unchanged]",
            default => "{$sym} {$this->package}: {$this->from?->normalized} -> {$this->to?->normalized} [{$this->type->value}]",
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'package' => $this->package,
            'type' => $this->type->value,
            'from' => $this->from?->normalized,
            'to' => $this->to?->normalized,
            'breaking' => $this->isBreaking,
        ];
    }
}
