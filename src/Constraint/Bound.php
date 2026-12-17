<?php

declare(strict_types=1);

namespace LockWire\Constraint;

use LockWire\SemVer\Version;

/**
 * Represents a lower or upper endpoint of a VersionInterval.
 */
final class Bound
{
    public bool $isUnbounded {
        get => $this->version === null;
    }

    public bool $isBounded {
        get => $this->version !== null;
    }

    private function __construct(
        public private(set) ?Version $version,
        public private(set) bool $inclusive,
    ) {
    }

    public static function unbounded(): self
    {
        return new self(null, false);
    }

    public static function inclusive(Version $version): self
    {
        return new self($version->withoutBuild(), true);
    }

    public static function exclusive(Version $version): self
    {
        return new self($version->withoutBuild(), false);
    }

    public function flipInclusivity(): self
    {
        if ($this->version === null) {
            return self::unbounded();
        }
        return new self($this->version, !$this->inclusive);
    }

    public function equals(self $other): bool
    {
        if ($this->version === null && $other->version === null) {
            return true;
        }
        if ($this->version === null || $other->version === null) {
            return false;
        }
        return $this->inclusive === $other->inclusive
            && $this->version->equals($other->version);
    }

    /**
     * Compare two lower bounds in the total order (-inf < [v < (v).
     */
    public static function compareLower(self $a, self $b): int
    {
        if ($a->version === null && $b->version === null) {
            return 0;
        }
        if ($a->version === null) {
            return -1;
        }
        if ($b->version === null) {
            return 1;
        }

        $cmp = $a->version->compareTo($b->version);
        if ($cmp !== 0) {
            return $cmp;
        }

        // Inclusive [v starts earlier than exclusive (v
        return match (true) {
            $a->inclusive === $b->inclusive => 0,
            $a->inclusive => -1,
            default => 1,
        };
    }

    /**
     * Compare two upper bounds in the total order (v) < v] < +inf.
     */
    public static function compareUpper(self $a, self $b): int
    {
        if ($a->version === null && $b->version === null) {
            return 0;
        }
        if ($a->version === null) {
            return 1;
        }
        if ($b->version === null) {
            return -1;
        }

        $cmp = $a->version->compareTo($b->version);
        if ($cmp !== 0) {
            return $cmp;
        }

        // Exclusive v) ends earlier than inclusive v]
        return match (true) {
            $a->inclusive === $b->inclusive => 0,
            $a->inclusive => 1,
            default => -1,
        };
    }

    public static function maxLower(self $a, self $b): self
    {
        return self::compareLower($a, $b) >= 0 ? $a : $b;
    }

    public static function minLower(self $a, self $b): self
    {
        return self::compareLower($a, $b) <= 0 ? $a : $b;
    }

    public static function minUpper(self $a, self $b): self
    {
        return self::compareUpper($a, $b) <= 0 ? $a : $b;
    }

    public static function maxUpper(self $a, self $b): self
    {
        return self::compareUpper($a, $b) >= 0 ? $a : $b;
    }
}
