<?php

declare(strict_types=1);

namespace LockWire\Constraint;

use LockWire\Exceptions\InvalidConstraintException;
use LockWire\SemVer\Version;

/**
 * Compiles Composer / NPM / SemVer constraint expressions into canonical ConstraintSet intervals.
 *
 * Supported syntax:
 *   - Caret:       ^1.2.3, ^0.2.3, ^0.0.3, ^1.2, ^1
 *   - Tilde:       ~1.2.3, ~1.2, ~1
 *   - Wildcards:   *, 1.*, 1.2.*, 1.x, 1.2.X
 *   - Hyphen:      1.2 - 2.3.4, 1.0.0 - 2.0
 *   - Comparators: >=, <=, !=, ==, =, >, <
 *   - Logical AND: comma (,) or whitespace
 *   - Logical OR:  || or |
 */
final class ConstraintParser
{
    public static function parse(string $expression): ConstraintSet
    {
        $trimmed = trim($expression);
        if ($trimmed === '') {
            throw new InvalidConstraintException('Version constraint expression cannot be empty.');
        }

        // Split top-level OR branches on || or |
        $orBranches = preg_split('/\s*\|\|?\s*/', $trimmed);
        if ($orBranches === false || $orBranches === []) {
            throw new InvalidConstraintException("Unable to parse constraint: '{$expression}'.");
        }

        $union = ConstraintSet::empty();

        foreach ($orBranches as $branch) {
            $branch = trim($branch);
            if ($branch === '') {
                throw new InvalidConstraintException("Empty OR branch in constraint: '{$expression}'.");
            }

            $union = $union->union(self::parseAndBranch($branch));
        }

        return $union;
    }

    private static function parseAndBranch(string $branch): ConstraintSet
    {
        // Normalize commas to spaces, normalize operator spacing (e.g. ">= 1.0" -> ">=1.0")
        $normalized = str_replace(',', ' ', $branch);
        $normalized = preg_replace('/\s+/', ' ', trim($normalized)) ?? '';

        // Handle hyphen range: "<partial-or-full> - <partial-or-full>"
        if (preg_match('/^(?P<low>[^\s]+)\s+-\s+(?P<high>[^\s]+)$/', $normalized, $m)) {
            return self::parseHyphenRange($m['low'], $m['high']);
        }

        // Attach standalone operators to their version operand: ">= 1.2" -> ">=1.2"
        $normalized = preg_replace('/(>=|<=|!=|==|=|>|<|\^|~)\s+/', '$1', $normalized) ?? '';

        $tokens = preg_split('/\s+/', $normalized);
        if ($tokens === false || $tokens === []) {
            throw new InvalidConstraintException("Empty AND branch: '{$branch}'.");
        }

        $result = ConstraintSet::any();
        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            $result = $result->intersect(self::parseToken($token));
        }

        return $result;
    }

    private static function parseToken(string $token): ConstraintSet
    {
        if (in_array($token, ['*', 'x', 'X', '*.*', '*.*.*', 'x.x', 'x.x.x'], true)) {
            return ConstraintSet::any();
        }

        // Caret range: ^1.2.3, ^0.2.3, ^0.0.3, ^1.2, ^1
        if (str_starts_with($token, '^')) {
            return self::parseCaret(substr($token, 1));
        }

        // Tilde range: ~1.2.3, ~1.2, ~1
        if (str_starts_with($token, '~')) {
            return self::parseTilde(substr($token, 1));
        }

        // Explicit comparison operators
        if (preg_match('/^(>=|<=|!=|==|=|>|<)(.+)$/', $token, $m)) {
            return self::parseComparator($m[1], $m[2]);
        }

        // Wildcard version: 1.*, 1.2.*, 1.x, 1.2.X
        if (self::isWildcardToken($token)) {
            return self::parseWildcard($token);
        }

        // Bare version (exact or partial): 1.2.3 or 1.2 or 1
        return self::parseComparator('=', $token);
    }

    private static function parseCaret(string $raw): ConstraintSet
    {
        $parts = self::parsePartialVersion($raw);
        $lower = $parts['version'];

        $major = $parts['major'];
        $minor = $parts['minor'];
        $patch = $parts['patch'];
        $precision = $parts['precision'];

        if ($major > 0) {
            $upper = new Version($major + 1, 0, 0);
        } elseif ($precision === 1) {
            // ^0 -> >=0.0.0 <1.0.0
            $upper = new Version(1, 0, 0);
        } elseif ($minor > 0 || $precision === 2) {
            // ^0.2.3 -> >=0.2.3 <0.3.0 ; ^0.0 -> >=0.0.0 <0.1.0
            $upper = new Version(0, $minor + 1, 0);
        } else {
            // ^0.0.3 -> >=0.0.3 <0.0.4
            $upper = new Version(0, 0, $patch + 1);
        }

        return ConstraintSet::fromInterval(new VersionInterval(
            Bound::inclusive($lower),
            Bound::exclusive($upper),
        ));
    }

    /**
     * Composer tilde semantics:
     *   ~1.2.3 => >=1.2.3 <1.3.0
     *   ~1.2   => >=1.2.0 <2.0.0
     *   ~1     => >=1.0.0 <2.0.0
     */
    private static function parseTilde(string $raw): ConstraintSet
    {
        $parts = self::parsePartialVersion($raw);
        $lower = $parts['version'];

        $upper = match ($parts['precision']) {
            3 => new Version($parts['major'], $parts['minor'] + 1, 0),
            default => new Version($parts['major'] + 1, 0, 0),
        };

        return ConstraintSet::fromInterval(new VersionInterval(
            Bound::inclusive($lower),
            Bound::exclusive($upper),
        ));
    }

    private static function parseHyphenRange(string $lowRaw, string $highRaw): ConstraintSet
    {
        $low = self::parsePartialVersion($lowRaw);
        $high = self::parsePartialVersion($highRaw);

        $lowerBound = Bound::inclusive($low['version']);

        $upperBound = match ($high['precision']) {
            1 => Bound::exclusive(new Version($high['major'] + 1, 0, 0)),
            2 => Bound::exclusive(new Version($high['major'], $high['minor'] + 1, 0)),
            default => Bound::inclusive($high['version']),
        };

        return ConstraintSet::fromInterval(new VersionInterval($lowerBound, $upperBound));
    }

    private static function parseWildcard(string $token): ConstraintSet
    {
        $clean = ltrim($token, 'vV');
        $segments = explode('.', $clean);

        if (count($segments) < 2 || count($segments) > 3) {
            throw new InvalidConstraintException("Invalid wildcard constraint: '{$token}'.");
        }

        if (!self::isWildcardSegment($segments[count($segments) - 1])) {
            throw new InvalidConstraintException("Invalid wildcard constraint: '{$token}'.");
        }

        if (self::isWildcardSegment($segments[0])) {
            return ConstraintSet::any();
        }

        $major = self::parseNonNegativeInt($segments[0], $token);

        if (self::isWildcardSegment($segments[1])) {
            // 1.* or 1.*.* -> >=1.0.0 <2.0.0
            return ConstraintSet::fromInterval(new VersionInterval(
                Bound::inclusive(new Version($major, 0, 0)),
                Bound::exclusive(new Version($major + 1, 0, 0)),
            ));
        }

        $minor = self::parseNonNegativeInt($segments[1], $token);

        // 1.2.* -> >=1.2.0 <1.3.0
        return ConstraintSet::fromInterval(new VersionInterval(
            Bound::inclusive(new Version($major, $minor, 0)),
            Bound::exclusive(new Version($major, $minor + 1, 0)),
        ));
    }

    private static function parseComparator(string $operator, string $rawVersion): ConstraintSet
    {
        if (self::isWildcardToken($rawVersion)) {
            $base = self::parseWildcard($rawVersion);
            return match ($operator) {
                '=', '==' => $base,
                '!=' => $base->complement(),
                default => throw new InvalidConstraintException(
                    "Operator '{$operator}' cannot be combined with wildcard '{$rawVersion}'."
                ),
            };
        }

        $parts = self::parsePartialVersion($rawVersion);
        $v = $parts['version'];
        $precision = $parts['precision'];

        $upperNext = match ($precision) {
            1 => new Version($parts['major'] + 1, 0, 0),
            2 => new Version($parts['major'], $parts['minor'] + 1, 0),
            default => null,
        };

        return match ($operator) {
            '=', '==' => $precision === 3
                ? ConstraintSet::fromInterval(VersionInterval::exact($v))
                : ConstraintSet::fromInterval(new VersionInterval(
                    Bound::inclusive($v),
                    Bound::exclusive($upperNext),
                )),

            '!=' => $precision === 3
                ? ConstraintSet::fromInterval(VersionInterval::exact($v))->complement()
                : ConstraintSet::fromInterval(new VersionInterval(
                    Bound::inclusive($v),
                    Bound::exclusive($upperNext),
                ))->complement(),

            '>=' => ConstraintSet::fromInterval(new VersionInterval(
                Bound::inclusive($v),
                Bound::unbounded(),
            )),

            '>' => $precision === 3
                ? ConstraintSet::fromInterval(new VersionInterval(
                    Bound::exclusive($v),
                    Bound::unbounded(),
                ))
                : ConstraintSet::fromInterval(new VersionInterval(
                    Bound::inclusive($upperNext),
                    Bound::unbounded(),
                )),

            '<=' => $precision === 3
                ? ConstraintSet::fromInterval(new VersionInterval(
                    Bound::unbounded(),
                    Bound::inclusive($v),
                ))
                : ConstraintSet::fromInterval(new VersionInterval(
                    Bound::unbounded(),
                    Bound::exclusive($upperNext),
                )),

            '<' => ConstraintSet::fromInterval(new VersionInterval(
                Bound::unbounded(),
                Bound::exclusive($v),
            )),

            default => throw new InvalidConstraintException("Unsupported comparator operator: '{$operator}'."),
        };
    }

    private static function isWildcardToken(string $token): bool
    {
        $core = preg_split('/[-+]/', $token, 2)[0] ?? $token;
        return str_contains($core, '*')
            || (bool) preg_match('/(?:^|\.)[xX](?:\.|$)/', $core);
    }

    private static function isWildcardSegment(string $segment): bool
    {
        return in_array($segment, ['*', 'x', 'X'], true);
    }

    private static function parseNonNegativeInt(string $segment, string $context): int
    {
        if (!preg_match('/^(?:0|[1-9]\d*)$/', $segment)) {
            throw new InvalidConstraintException("Invalid numeric version segment '{$segment}' in '{$context}'.");
        }
        return (int) $segment;
    }

    /**
     * Parses a full or partial version (e.g. "1", "1.2", "1.2.3", "1.2.3-rc.1+meta").
     *
     * @return array{version: Version, major: int, minor: int, patch: int, precision: int}
     */
    private static function parsePartialVersion(string $raw): array
    {
        $pattern = '/^v?(?P<major>0|[1-9]\d*)(?:\.(?P<minor>0|[1-9]\d*)(?:\.(?P<patch>0|[1-9]\d*))?)?'
            . '(?:-(?P<prerelease>(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?'
            . '(?:\+(?P<build>[0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/';

        if (!preg_match($pattern, $raw, $m)) {
            throw new InvalidConstraintException("Invalid version token in constraint: '{$raw}'.");
        }

        $major = (int) $m['major'];
        $hasMinor = isset($m['minor']) && $m['minor'] !== '';
        $hasPatch = isset($m['patch']) && $m['patch'] !== '';

        $minor = $hasMinor ? (int) $m['minor'] : 0;
        $patch = $hasPatch ? (int) $m['patch'] : 0;
        $precision = $hasPatch ? 3 : ($hasMinor ? 2 : 1);

        $pre = isset($m['prerelease']) && $m['prerelease'] !== ''
            ? explode('.', $m['prerelease'])
            : [];

        $build = isset($m['build']) && $m['build'] !== ''
            ? explode('.', $m['build'])
            : [];

        if ($pre !== [] && $precision < 3) {
            // Treat explicit pre-release tag on partial version (e.g. 1.2-beta.1 -> 1.2.0-beta.1) as exact
            $precision = 3;
        }

        return [
            'version' => new Version($major, $minor, $patch, $pre, $build),
            'major' => $major,
            'minor' => $minor,
            'patch' => $patch,
            'precision' => $precision,
        ];
    }
}
