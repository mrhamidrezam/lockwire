<?php

declare(strict_types=1);

namespace LockWire\Constraint;

use LockWire\SemVer\Version;
use Stringable;

/**
 * Canonical disjoint, sorted union of VersionInterval objects supporting exact Boolean set algebra.
 */
final class ConstraintSet implements Stringable
{
    /** @var list<VersionInterval> */
    public private(set) array $intervals;

    public bool $isEmpty {
        get => $this->intervals === [];
    }

    public bool $isUnbounded {
        get => count($this->intervals) === 1 && $this->intervals[0]->isUnbounded;
    }

    public int $intervalCount {
        get => count($this->intervals);
    }

    public string $canonical {
        get {
            if ($this->intervals === []) {
                return '<empty>';
            }
            return implode(' || ', array_map(
                static fn(VersionInterval $i): string => $i->toConstraintString(),
                $this->intervals,
            ));
        }
    }

    public string $notation {
        get {
            if ($this->intervals === []) {
                return '∅';
            }
            return implode(' ∪ ', array_map(
                static fn(VersionInterval $i): string => $i->toNotation(),
                $this->intervals,
            ));
        }
    }

    /**
     * @param list<VersionInterval> $intervals
     */
    public function __construct(array $intervals)
    {
        $this->intervals = self::normalize($intervals);
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function any(): self
    {
        return new self([VersionInterval::any()]);
    }

    public static function fromInterval(VersionInterval $interval): self
    {
        return $interval->isEmpty ? self::empty() : new self([$interval]);
    }

    public static function parse(string $expression): self
    {
        return ConstraintParser::parse($expression);
    }

    public function matches(Version $version, bool $allowPreRelease = false): bool
    {
        return array_any(
            $this->intervals,
            static function (VersionInterval $interval) use ($version, $allowPreRelease): bool {
                if (!$interval->contains($version)) {
                    return false;
                }

                if ($version->isPreRelease) {
                    // Exclusive stable upper bound like <2.0.0 must never match 2.0.0-alpha.1
                    if ($interval->upper->version !== null
                        && !$interval->upper->inclusive
                        && $interval->upper->version->isStable
                        && $version->sameCore($interval->upper->version)
                    ) {
                        return false;
                    }

                    if (!$allowPreRelease && !$interval->allowsPreReleaseFor($version)) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    public function intersect(self $other): self
    {
        if ($this->isEmpty || $other->isEmpty) {
            return self::empty();
        }

        $result = [];
        foreach ($this->intervals as $a) {
            foreach ($other->intervals as $b) {
                $hit = $a->intersect($b);
                if ($hit !== null) {
                    $result[] = $hit;
                }
            }
        }

        return new self($result);
    }

    public function union(self $other): self
    {
        if ($this->isEmpty) {
            return $other;
        }
        if ($other->isEmpty) {
            return $this;
        }

        return new self([...$this->intervals, ...$other->intervals]);
    }

    public function complement(): self
    {
        if ($this->isEmpty) {
            return self::any();
        }

        $result = [];
        $cursor = Bound::unbounded();

        foreach ($this->intervals as $interval) {
            if ($interval->lower->isBounded) {
                $gap = new VersionInterval($cursor, $interval->lower->flipInclusivity());
                if (!$gap->isEmpty) {
                    $result[] = $gap;
                }
            }

            if ($interval->upper->isUnbounded) {
                return new self($result);
            }

            $cursor = $interval->upper->flipInclusivity();
        }

        $tail = new VersionInterval($cursor, Bound::unbounded());
        if (!$tail->isEmpty) {
            $result[] = $tail;
        }

        return new self($result);
    }

    public function difference(self $other): self
    {
        return $this->intersect($other->complement());
    }

    /**
     * Returns true iff every version matched by $this is also matched by $other (A ⊆ B ⇔ A ∩ Bᶜ = ∅).
     */
    public function isSubsetOf(self $other): bool
    {
        return $this->intersect($other->complement())->isEmpty;
    }

    public function isSupersetOf(self $other): bool
    {
        return $other->isSubsetOf($this);
    }

    public function isDisjointWith(self $other): bool
    {
        return $this->intersect($other)->isEmpty;
    }

    public function equals(self $other): bool
    {
        if (count($this->intervals) !== count($other->intervals)) {
            return false;
        }

        foreach ($this->intervals as $idx => $interval) {
            if (!$interval->equals($other->intervals[$idx])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<Version> $versions
     * @return list<Version>
     */
    public function filter(array $versions, bool $allowPreRelease = false): array
    {
        return array_values(array_filter(
            $versions,
            fn(Version $v): bool => $this->matches($v, $allowPreRelease),
        ));
    }

    /**
     * @param list<Version> $versions
     */
    public function highestMatching(array $versions, bool $allowPreRelease = false): ?Version
    {
        $matching = $this->filter($versions, $allowPreRelease);
        if ($matching === []) {
            return null;
        }

        usort($matching, static fn(Version $a, Version $b): int => $b->compareTo($a));
        return $matching[0];
    }

    /**
     * @param list<Version> $versions
     */
    public function lowestMatching(array $versions, bool $allowPreRelease = false): ?Version
    {
        $matching = $this->filter($versions, $allowPreRelease);
        if ($matching === []) {
            return null;
        }

        usort($matching, static fn(Version $a, Version $b): int => $a->compareTo($b));
        return $matching[0];
    }

    /**
     * @param list<VersionInterval> $intervals
     * @return list<VersionInterval>
     */
    private static function normalize(array $intervals): array
    {
        $nonEmpty = array_values(array_filter(
            $intervals,
            static fn(VersionInterval $i): bool => !$i->isEmpty,
        ));

        if ($nonEmpty === []) {
            return [];
        }

        usort($nonEmpty, static function (VersionInterval $a, VersionInterval $b): int {
            $cmp = Bound::compareLower($a->lower, $b->lower);
            return $cmp !== 0 ? $cmp : Bound::compareUpper($a->upper, $b->upper);
        });

        $merged = [$nonEmpty[0]];
        $count = count($nonEmpty);

        for ($i = 1; $i < $count; $i++) {
            $lastIndex = count($merged) - 1;
            $current = $nonEmpty[$i];

            if ($merged[$lastIndex]->touchesOrOverlaps($current)) {
                $merged[$lastIndex] = $merged[$lastIndex]->mergeWith($current);
            } else {
                $merged[] = $current;
            }
        }

        return $merged;
    }

    public function __toString(): string
    {
        return $this->canonical;
    }
}
