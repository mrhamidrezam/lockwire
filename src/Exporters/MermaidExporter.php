<?php

declare(strict_types=1);

namespace LockWire\Exporters;

use LockWire\Diff\ChangeType;
use LockWire\Diff\LockDiff;
use LockWire\Solver\ResolutionResult;

/**
 * Exports resolved dependency graphs and lockfile diffs as Mermaid flowcharts.
 */
final class MermaidExporter
{
    public static function exportResolution(ResolutionResult $result, string $direction = 'TD'): string
    {
        $lines = ["flowchart {$direction}"];
        $lines[] = '    root(["root"])';

        if ($result->hasConflicts) {
            $lines[] = '    conflict["Unsatisfiable Constraints"]';
            $lines[] = '    root -.-> conflict';
            foreach ($result->conflicts as $idx => $conflict) {
                $id = 'c_' . $idx;
                $label = self::escapeLabel($conflict->package . ': ' . $conflict->summary);
                $lines[] = "    {$id}[\"{$label}\"]";
                $lines[] = "    conflict --> {$id}";
            }
            $lines[] = '    style conflict fill:#7f1d1d,stroke:#ef4444,color:#fef2f2';
            return implode("\n", $lines);
        }

        $ids = [];
        $counter = 0;
        foreach ($result->packages as $name => $release) {
            $id = 'pkg_' . $counter++;
            $ids[$name] = $id;
            $label = self::escapeLabel("{$name}@{$release->version->normalized}");
            $lines[] = "    {$id}[\"{$label}\"]";
        }

        foreach ($result->rootRequirements as $pkgName => $constraint) {
            if (isset($ids[$pkgName])) {
                $edge = self::escapeLabel($constraint);
                $lines[] = "    root -->|\"{$edge}\"| {$ids[$pkgName]}";
            }
        }

        foreach ($result->packages as $name => $release) {
            $fromId = $ids[$name];
            foreach ($release->rawDependencies as $depName => $constraint) {
                if (isset($ids[$depName])) {
                    $edge = self::escapeLabel($constraint);
                    $lines[] = "    {$fromId} -->|\"{$edge}\"| {$ids[$depName]}";
                }
            }
        }

        $lines[] = '    style root fill:#0f172a,stroke:#38bdf8,color:#f8fafc';
        return implode("\n", $lines);
    }

    public static function exportDiff(LockDiff $diff): string
    {
        $lines = ['flowchart LR'];
        $lines[] = '    before(["Before"])';
        $lines[] = '    after(["After"])';

        foreach ($diff->changes as $idx => $change) {
            if ($change->type === ChangeType::Unchanged) {
                continue;
            }
            $id = 'chg_' . $idx;
            $fromStr = $change->from?->normalized ?? 'none';
            $toStr = $change->to?->normalized ?? 'removed';
            $label = self::escapeLabel("{$change->package}: {$fromStr} -> {$toStr}");
            $lines[] = "    {$id}[\"{$label}\"]";
            $lines[] = "    before --> {$id} --> after";

            $style = match (true) {
                $change->isBreaking => 'fill:#7f1d1d,stroke:#ef4444,color:#fef2f2',
                $change->type === ChangeType::Added => 'fill:#14532d,stroke:#22c55e,color:#f0fdf4',
                default => 'fill:#1e3a5f,stroke:#38bdf8,color:#f0f9ff',
            };
            $lines[] = "    style {$id} {$style}";
        }

        return implode("\n", $lines);
    }

    private static function escapeLabel(string $text): string
    {
        return str_replace(['"', "\n", "\r"], ["'", ' ', ''], $text);
    }
}
