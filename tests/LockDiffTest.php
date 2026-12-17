<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Diff\ChangeType;
use LockWire\Diff\LockDiff;

final class LockDiffTest extends TestCase
{
    public function testClassifiesAllUpgradeDowngradeAndBreakingTransitions(): void
    {
        $before = [
            'pkg/unchanged' => '1.2.3',
            'pkg/patch' => '1.2.3',
            'pkg/minor' => '1.2.3',
            'pkg/zero-minor' => '0.4.0',
            'pkg/major' => '1.9.0',
            'pkg/downgrade' => '2.1.0',
            'pkg/prerelease' => '2.0.0-alpha.1',
            'pkg/removed' => '3.0.0',
        ];

        $after = [
            'pkg/unchanged' => '1.2.3',
            'pkg/patch' => '1.2.4',
            'pkg/minor' => '1.5.0',
            'pkg/zero-minor' => '0.5.0',
            'pkg/major' => '2.0.0',
            'pkg/downgrade' => '2.0.5',
            'pkg/prerelease' => '2.0.0-beta.1',
            'pkg/added' => '1.0.0',
        ];

        $diff = LockDiff::compare($before, $after);

        $this->assertTrue($diff->hasBreakingChanges);
        $this->assertSame(8, $diff->totalChanges);
        $this->assertCount(1, $diff->byType(ChangeType::Added));
        $this->assertCount(1, $diff->byType(ChangeType::Removed));
        $this->assertCount(1, $diff->byType(ChangeType::MajorUpgrade));
        $this->assertCount(2, $diff->byType(ChangeType::MinorUpgrade));
        $this->assertCount(1, $diff->byType(ChangeType::PatchUpgrade));
        $this->assertCount(1, $diff->byType(ChangeType::Downgrade));
        $this->assertCount(1, $diff->byType(ChangeType::PreReleaseChange));
        $this->assertCount(1, $diff->byType(ChangeType::Unchanged));

        // 0.x minor bump, major upgrade, downgrade, and removal are all flagged as breaking
        $this->assertCount(4, $diff->breakingChanges);
    }

    public function testNonBreakingUpgradeReportsSafeStatus(): void
    {
        $diff = LockDiff::compare(
            ['acme/a' => '1.0.0', 'acme/b' => '2.1.0'],
            ['acme/a' => '1.2.0', 'acme/b' => '2.1.3', 'acme/c' => '1.0.0'],
        );

        $this->assertFalse($diff->hasBreakingChanges);
        $this->assertSame(3, $diff->totalChanges);
        $this->assertStringContains('acme/a: 1.0.0 -> 1.2.0', $diff->format());
    }
}
