<?php

declare(strict_types=1);

namespace LockWire\SemVer;

enum Stability: string
{
    case Stable = 'stable';
    case RC = 'rc';
    case Beta = 'beta';
    case Alpha = 'alpha';
    case Dev = 'dev';

    public function rank(): int
    {
        return match ($this) {
            self::Stable => 40,
            self::RC => 30,
            self::Beta => 20,
            self::Alpha => 10,
            self::Dev => 0,
        };
    }

    public function isAtLeast(self $minimum): bool
    {
        return $this->rank() >= $minimum->rank();
    }

    public static function fromPreRelease(array $identifiers): self
    {
        if ($identifiers === []) {
            return self::Stable;
        }

        $first = strtolower((string) $identifiers[0]);

        return match (true) {
            str_starts_with($first, 'rc') => self::RC,
            str_starts_with($first, 'beta') || $first === 'b' => self::Beta,
            str_starts_with($first, 'alpha') || $first === 'a' => self::Alpha,
            default => self::Dev,
        };
    }
}
