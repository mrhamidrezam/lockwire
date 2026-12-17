<?php

declare(strict_types=1);

namespace LockWire\Exporters;

use LockWire\Solver\ResolutionResult;

/**
 * Renders a resolved dependency graph as a readable Unicode tree with cycle detection.
 */
final class TreeExporter
{
    public static function export(ResolutionResult $result, string $rootLabel = 'root'): string
    {
        if ($result->hasConflicts) {
            return $result->formatConflicts();
        }

        $lines = [$rootLabel];
        $roots = array_keys($result->rootRequirements);
        sort($roots);

        $total = count($roots);
        foreach ($roots as $idx => $pkgName) {
            $isLast = $idx === $total - 1;
            $constraint = $result->rootRequirements[$pkgName];
            self::renderNode($result, $pkgName, $constraint, '', $isLast, [], $lines);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, true> $ancestors
     * @param list<string> $lines
     */
    private static function renderNode(
        ResolutionResult $result,
        string $pkgName,
        string $constraint,
        string $prefix,
        bool $isLast,
        array $ancestors,
        array &$lines,
    ): void {
        $connector = $isLast ? '└── ' : '├── ';
        $release = $result->packages[$pkgName] ?? null;

        if ($release === null) {
            $lines[] = "{$prefix}{$connector}{$pkgName} ({$constraint}) [unresolved]";
            return;
        }

        $tag = "{$release->name}@{$release->version->normalized} ({$constraint})";
        if ($release->deprecated) {
            $tag .= ' [DEPRECATED]';
        }

        if (isset($ancestors[$pkgName])) {
            $lines[] = "{$prefix}{$connector}{$tag} (*cycle*)";
            return;
        }

        $lines[] = "{$prefix}{$connector}{$tag}";

        $nextAncestors = $ancestors;
        $nextAncestors[$pkgName] = true;

        $deps = $release->rawDependencies;
        ksort($deps);
        $childPrefix = $prefix . ($isLast ? '    ' : '│   ');

        $depNames = array_keys($deps);
        $depCount = count($depNames);

        foreach ($depNames as $idx => $depName) {
            self::renderNode(
                $result,
                $depName,
                $deps[$depName],
                $childPrefix,
                $idx === $depCount - 1,
                $nextAncestors,
                $lines,
            );
        }
    }
}
