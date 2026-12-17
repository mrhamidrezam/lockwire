<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Diff\LockDiff;
use LockWire\Exporters\MermaidExporter;
use LockWire\Exporters\TreeExporter;
use LockWire\LockWire;
use LockWire\Solver\PackageRegistry;

final class ExportersTest extends TestCase
{
    public function testExportsUnicodeTreeWithCycleMarker(): void
    {
        $registry = (new PackageRegistry())
            ->register('acme/a', '1.0.0', ['acme/b' => '^1.0'])
            ->register('acme/b', '1.1.0', ['acme/a' => '^1.0']);

        $result = LockWire::resolve($registry, ['acme/a' => '^1.0']);
        $tree = TreeExporter::export($result, 'demo-app');

        $this->assertStringContains('demo-app', $tree);
        $this->assertStringContains('acme/a@1.0.0', $tree);
        $this->assertStringContains('acme/b@1.1.0', $tree);
        $this->assertStringContains('(*cycle*)', $tree);
    }

    public function testExportsMermaidGraphForSuccessConflictAndDiff(): void
    {
        $registry = (new PackageRegistry())
            ->register('acme/api', '1.2.0', ['acme/log' => '^1.0'])
            ->register('acme/log', '1.5.0');

        $ok = LockWire::resolve($registry, ['acme/api' => '^1.0']);
        $mmd = MermaidExporter::exportResolution($ok, 'LR');

        $this->assertStringContains('flowchart LR', $mmd);
        $this->assertStringContains('acme/api@1.2.0', $mmd);
        $this->assertStringContains('acme/log@1.5.0', $mmd);

        $fail = LockWire::resolve($registry, ['acme/missing' => '^1.0']);
        $mmdFail = MermaidExporter::exportResolution($fail);
        $this->assertStringContains('Unsatisfiable Constraints', $mmdFail);

        $diff = LockDiff::compare(['acme/log' => '1.0.0'], ['acme/log' => '2.0.0']);
        $mmdDiff = MermaidExporter::exportDiff($diff);
        $this->assertStringContains('flowchart LR', $mmdDiff);
        $this->assertStringContains('acme/log: 1.0.0 -> 2.0.0', $mmdDiff);
    }
}
