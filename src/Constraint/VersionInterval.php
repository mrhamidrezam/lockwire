<?php

declare(strict_types=1);

namespace LockWire\Constraint;

use LockWire\SemVer\Version;
use Stringable;

/**
 * A single contiguous interval in the SemVer 2.0.0 total order.
 */
final class VersionInterval implements Stringable
{
    public bool $isEmpty {
        get {
            if ($this->lower->version === null || $this->upper->version === null) {
                return false;
            }
            $cmp = $this->lower->version->compareTo($this->upper->version);
            if ($cmp > 0) {
                return true;
            }
            return $cmp === 0 && (!$this->lower->inclusive || !$this->upper->inclusive);
        }
    }

    public bool $isUnbounded {
        get => $this->lower->isUnbounded && $this->upper->isUnbounded;
    }

    public bool $isExact {
        get => $this->lower->version !== null
            && $this->upper->version !== null
            && $this->lower->inclusive
            && $this->upper->inclusive
            && $this->lower->version->equals($this->upper->version);
    }

    public function __construct(
        public private(set) Bound $lower,
        public private(set) Bound $upper,
    ) {
    }

    public static function any(): self
    {
        return new self(Bound::unbounded(), Bound::unbounded());
    }

    public static function exact(Version $version): self
    {
        return new self(Bound::inclusive($version), Bound::inclusive($version));
    }

    public function contains(Version $version): bool
    {
        if ($this->isEmpty) {
            return false;
        }

        if ($this->lower->version !== null) {
            $cmp = $version->compareTo($this->lower->version);
            if ($cmp < 0 || ($cmp === 0 && !$this->lower->inclusive)) {
                return false;
            }
        }

        if ($this->upper->version !== null) {
            $cmp = $version->compareTo($this->upper->version);
            if ($cmp > 0 || ($cmp === 0 && !$this->upper->inclusive)) {
                return false;
            }
        }

        return true;
    }

    public function intersect(self $other): ?self
    {
        if ($this->isEmpty || $other->isEmpty) {
            return null;
        }

        $interval = new self(
            Bound::maxLower($this->lower, $other->lower),
            Bound::minUpper($this->upper, $other->upper),
        );

        return $interval->isEmpty ? null : $interval;
    }

    /**
     * Returns true if two non-empty intervals overlap or are immediately adjacent (mergeable).
     */
    public function touchesOrOverlaps(self $other): bool
    {
        if ($this->isEmpty || $other->isEmpty) {
            return false;
        }

        // Order so $first has the smaller lower bound
        if (Bound::compareLower($this->lower, $other->lower) <= 0) {
            $first = $this;
            $second = $other;
        } else {
            $first = $other;
            $second = $this;
        }

        if ($first->upper->version === null || $second->lower->version === null) {
            return true;
        }

        $cmp = $first->upper->version->compareTo($second->lower->version);
        if ($cmp > 0) {
            return true;
        }

        return $cmp === 0 && ($first->upper->inclusive || $second->lower->inclusive);
    }

    public function mergeWith(self $other): self
    {
        return new self(
            Bound::minLower($this->lower, $other->lower),
            Bound::maxUpper($this->upper, $other->upper),
        );
    }

    public function equals(self $other): bool
    {
        return $this->lower->equals($other->lower) && $this->upper->equals($other->upper);
    }

    /**
     * Checks whether this interval explicitly references a pre-release on the same core tuple.
     */
    public function allowsPreReleaseFor(Version $version): bool
    {
        if ($this->lower->version !== null
            && $this->lower->version->isPreRelease
            && $this->lower->version->sameCore($version)
        ) {
            return true;
        }

        if ($this->upper->version !== null
            && $this->upper->version->isPreRelease
            && $this->upper->version->preRelease !== ['0']
            && $this->upper->version->sameCore($version)
        ) {
            return true;
        }

        return false;
    }

    public function toConstraintString(): string
    {
        if ($this->isEmpty) {
            return '<empty>';
        }
        if ($this->isUnbounded) {
            return '*';
        }
        if ($this->isExact) {
            return '=' . $this->lower->version?->normalized;
        }

        $parts = [];
        if ($this->lower->version !== null) {
            $op = $this->lower->inclusive ? '>=' : '>';
            $parts[] = $op . $this->lower->version->normalized;
        }
        if ($this->upper->version !== null) {
            $op = $this->upper->inclusive ? '<=' : '<';
            $parts[] = $op . $this->upper->version->normalized;
        }

        return implode(' ', $parts);
    }

    public function toNotation(): string
    {
        if ($this->isEmpty) {
            return '∅';
        }

        $left = $this->lower->version === null
            ? '(-∞'
            : ($this->lower->inclusive ? '[' : '(') . $this->lower->version->normalized;

        $right = $this->upper->version === null
            ? '+∞)'
            : $this->upper->version->normalized . ($this->upper->inclusive ? ']' : ')');

        return "{$left}, {$right}";
    }

    public function __toString(): string
    {
        return $this->toConstraintString();
    }
}
