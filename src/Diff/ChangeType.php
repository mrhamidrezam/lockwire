<?php

declare(strict_types=1);

namespace LockWire\Diff;

enum ChangeType: string
{
    case Added = 'added';
    case Removed = 'removed';
    case MajorUpgrade = 'major_upgrade';
    case MinorUpgrade = 'minor_upgrade';
    case PatchUpgrade = 'patch_upgrade';
    case PreReleaseChange = 'prerelease_change';
    case Downgrade = 'downgrade';
    case Unchanged = 'unchanged';

    public function isBreaking(): bool
    {
        return match ($this) {
            self::Removed, self::MajorUpgrade, self::Downgrade => true,
            default => false,
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Added => '+',
            self::Removed => '-',
            self::MajorUpgrade => '!!',
            self::MinorUpgrade => '^',
            self::PatchUpgrade => '~',
            self::PreReleaseChange => '±',
            self::Downgrade => '↓',
            self::Unchanged => '=',
        };
    }
}
