<?php

declare(strict_types=1);

namespace LockWire\SemVer;

use LockWire\Constraint\ConstraintParser;
use LockWire\Constraint\ConstraintSet;
use LockWire\Exceptions\InvalidVersionException;
use Stringable;

/**
 * Immutable SemVer 2.0.0 version value object using PHP 8.4 asymmetric visibility and property hooks.
 */
final class Version implements Stringable
{
    private const string SEMVER_PATTERN =
        '/^v?(?P<major>0|[1-9]\d*)\.(?P<minor>0|[1-9]\d*)\.(?P<patch>0|[1-9]\d*)'
        . '(?:-(?P<prerelease>(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?'
        . '(?:\+(?P<build>[0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

    /** @var list<string> */
    public private(set) array $preRelease;

    /** @var list<string> */
    public private(set) array $build;

    public bool $isPreRelease {
        get => $this->preRelease !== [];
    }

    public bool $isStable {
        get => $this->preRelease === [];
    }

    public Stability $stability {
        get => Stability::fromPreRelease($this->preRelease);
    }

    public string $core {
        get => "{$this->major}.{$this->minor}.{$this->patch}";
    }

    public string $preReleaseString {
        get => implode('.', $this->preRelease);
    }

    public string $buildString {
        get => implode('.', $this->build);
    }

    public string $normalized {
        get {
            $out = $this->core;
            if ($this->preRelease !== []) {
                $out .= '-' . $this->preReleaseString;
            }
            if ($this->build !== []) {
                $out .= '+' . $this->buildString;
            }
            return $out;
        }
    }

    /**
     * @param list<string> $preRelease
     * @param list<string> $build
     */
    public function __construct(
        public private(set) int $major,
        public private(set) int $minor,
        public private(set) int $patch,
        array $preRelease = [],
        array $build = [],
    ) {
        if ($major < 0 || $minor < 0 || $patch < 0) {
            throw new InvalidVersionException('Version core numbers must be non-negative integers.');
        }

        foreach ($preRelease as $id) {
            if (!is_string($id) || $id === '' || !preg_match('/^(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)$/', $id)) {
                throw new InvalidVersionException("Invalid SemVer 2.0.0 pre-release identifier: '{$id}'.");
            }
        }

        foreach ($build as $id) {
            if (!is_string($id) || $id === '' || !preg_match('/^[0-9a-zA-Z-]+$/', $id)) {
                throw new InvalidVersionException("Invalid SemVer 2.0.0 build metadata identifier: '{$id}'.");
            }
        }

        $this->preRelease = array_values($preRelease);
        $this->build = array_values($build);
    }

    public static function parse(string $input): self
    {
        $trimmed = trim($input);
        if ($trimmed === '' || !preg_match(self::SEMVER_PATTERN, $trimmed, $matches)) {
            throw new InvalidVersionException("Invalid SemVer 2.0.0 version string: '{$input}'.");
        }

        $pre = isset($matches['prerelease']) && $matches['prerelease'] !== ''
            ? explode('.', $matches['prerelease'])
            : [];

        $build = isset($matches['build']) && $matches['build'] !== ''
            ? explode('.', $matches['build'])
            : [];

        return new self(
            (int) $matches['major'],
            (int) $matches['minor'],
            (int) $matches['patch'],
            $pre,
            $build,
        );
    }

    public static function tryParse(string $input): ?self
    {
        try {
            return self::parse($input);
        } catch (InvalidVersionException) {
            return null;
        }
    }

    /**
     * SemVer 2.0.0 Section 11 precedence comparison. Build metadata is intentionally ignored.
     *
     * @return int -1 if $this < $other, 0 if equal precedence, 1 if $this > $other
     */
    public function compareTo(self $other): int
    {
        $coreCmp = [$this->major, $this->minor, $this->patch] <=> [$other->major, $other->minor, $other->patch];
        if ($coreCmp !== 0) {
            return $coreCmp;
        }

        $thisHasPre = $this->preRelease !== [];
        $otherHasPre = $other->preRelease !== [];

        if (!$thisHasPre && !$otherHasPre) {
            return 0;
        }
        if (!$thisHasPre && $otherHasPre) {
            return 1;
        }
        if ($thisHasPre && !$otherHasPre) {
            return -1;
        }

        $countA = count($this->preRelease);
        $countB = count($other->preRelease);
        $minCount = min($countA, $countB);

        for ($i = 0; $i < $minCount; $i++) {
            $idA = $this->preRelease[$i];
            $idB = $other->preRelease[$i];

            if ($idA === $idB) {
                continue;
            }

            $numA = ctype_digit($idA);
            $numB = ctype_digit($idB);

            if ($numA && $numB) {
                $lenCmp = strlen($idA) <=> strlen($idB);
                return $lenCmp !== 0 ? $lenCmp : strcmp($idA, $idB) <=> 0;
            }
            if ($numA && !$numB) {
                return -1;
            }
            if (!$numA && $numB) {
                return 1;
            }

            return strcmp($idA, $idB) <=> 0;
        }

        return $countA <=> $countB;
    }

    public function equals(self $other): bool
    {
        return $this->compareTo($other) === 0;
    }

    public function isLessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    public function isLessThanOrEqual(self $other): bool
    {
        return $this->compareTo($other) <= 0;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function isGreaterThanOrEqual(self $other): bool
    {
        return $this->compareTo($other) >= 0;
    }

    public function sameCore(self $other): bool
    {
        return $this->major === $other->major
            && $this->minor === $other->minor
            && $this->patch === $other->patch;
    }

    public function withoutBuild(): self
    {
        return new self($this->major, $this->minor, $this->patch, $this->preRelease, []);
    }

    public function withoutPreRelease(): self
    {
        return new self($this->major, $this->minor, $this->patch);
    }

    /**
     * Lowest possible pre-release boundary for this core tuple (X.Y.Z-0).
     * Used as an exclusive upper bound so `<2.0.0-0` cleanly excludes `2.0.0-alpha.1`.
     */
    public function lowestPreRelease(): self
    {
        return new self($this->major, $this->minor, $this->patch, ['0']);
    }

    public function nextMajor(): self
    {
        return new self($this->major + 1, 0, 0);
    }

    public function nextMinor(): self
    {
        return new self($this->major, $this->minor + 1, 0);
    }

    public function nextPatch(): self
    {
        return new self($this->major, $this->minor, $this->patch + 1);
    }

    public function satisfies(string|ConstraintSet $constraint, bool $allowPreRelease = false): bool
    {
        $set = is_string($constraint) ? ConstraintParser::parse($constraint) : $constraint;
        return $set->matches($this, $allowPreRelease);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'normalized' => $this->normalized,
            'core' => $this->core,
            'major' => $this->major,
            'minor' => $this->minor,
            'patch' => $this->patch,
            'preRelease' => $this->preRelease,
            'build' => $this->build,
            'stability' => $this->stability->value,
            'isStable' => $this->isStable,
            'nextPatch' => $this->nextPatch()->normalized,
            'nextMinor' => $this->nextMinor()->normalized,
            'nextMajor' => $this->nextMajor()->normalized,
        ];
    }

    public function __toString(): string
    {
        return $this->normalized;
    }
}
