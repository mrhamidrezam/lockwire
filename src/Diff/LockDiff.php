<?php

declare(strict_types=1);

namespace LockWire\Diff;

use LockWire\SemVer\Version;
use LockWire\Solver\ResolutionResult;

/**
 * Compares two lockfile snapshots (arrays or ResolutionResults) and classifies semantic risk.
 */
final class LockDiff
{
    /** @var list<PackageChange> */
    public private(set) array $changes;

    public bool $hasBreakingChanges {
        get => array_any($this->changes, static fn(PackageChange $c): bool => $c->isBreaking);
    }

    public int $totalChanges {
        get => count(array_filter(
            $this->changes,
            static fn(PackageChange $c): bool => $c->type !== ChangeType::Unchanged,
        ));
    }

    /** @var list<PackageChange> */
    public array $breakingChanges {
        get => array_values(array_filter(
            $this->changes,
            static fn(PackageChange $c): bool => $c->isBreaking,
        ));
    }

    /**
     * @param list<PackageChange> $changes
     */
    private function __construct(array $changes)
    {
        $this->changes = $changes;
    }

    /**
     * @param array<string, string|Version>|ResolutionResult $before
     * @param array<string, string|Version>|ResolutionResult $after
     */
    public static function compare(array|ResolutionResult $before, array|ResolutionResult $after): self
    {
        $beforeMap = self::normalizeMap($before);
        $afterMap = self::normalizeMap($after);

        $allPackages = array_values(array_unique([...array_keys($beforeMap), ...array_keys($afterMap)]));
        sort($allPackages);

        $changes = [];
        foreach ($allPackages as $pkg) {
            $old = $beforeMap[$pkg] ?? null;
            $new = $afterMap[$pkg] ?? null;

            $type = self::classify($old, $new);
            $changes[] = new PackageChange($pkg, $type, $old, $new);
        }

        return new self($changes);
    }

    /**
     * @return list<PackageChange>
     */
    public function byType(ChangeType $type): array
    {
        return array_values(array_filter(
            $this->changes,
            static fn(PackageChange $c): bool => $c->type === $type,
        ));
    }

    public function format(bool $includeUnchanged = false): string
    {
        $lines = [];
        foreach ($this->changes as $change) {
            if (!$includeUnchanged && $change->type === ChangeType::Unchanged) {
                continue;
            }
            $lines[] = $change->format();
        }

        if ($lines === []) {
            return 'No lockfile changes detected.';
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'totalChanges' => $this->totalChanges,
            'hasBreakingChanges' => $this->hasBreakingChanges,
            'changes' => array_map(
                static fn(PackageChange $c): array => $c->toArray(),
                $this->changes,
            ),
        ];
    }

    private static function classify(?Version $old, ?Version $new): ChangeType
    {
        if ($old === null && $new !== null) {
            return ChangeType::Added;
        }
        if ($old !== null && $new === null) {
            return ChangeType::Removed;
        }
        assert($old !== null && $new !== null);

        $cmp = $old->compareTo($new);
        if ($cmp === 0) {
            return ChangeType::Unchanged;
        }
        if ($cmp > 0) {
            return ChangeType::Downgrade;
        }

        if ($new->major > $old->major) {
            return ChangeType::MajorUpgrade;
        }
        if ($new->minor > $old->minor) {
            return ChangeType::MinorUpgrade;
        }
        if ($new->patch > $old->patch) {
            return ChangeType::PatchUpgrade;
        }

        return ChangeType::PreReleaseChange;
    }

    /**
     * @param array<string, string|Version>|ResolutionResult $source
     * @return array<string, Version>
     */
    private static function normalizeMap(array|ResolutionResult $source): array
    {
        if ($source instanceof ResolutionResult) {
            return $source->versions;
        }

        $out = [];
        foreach ($source as $pkg => $ver) {
            $out[$pkg] = $ver instanceof Version ? $ver : Version::parse($ver);
        }
        return $out;
    }
}
