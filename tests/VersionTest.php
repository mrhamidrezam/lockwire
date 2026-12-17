<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Exceptions\InvalidVersionException;
use LockWire\SemVer\Stability;
use LockWire\SemVer\Version;

final class VersionTest extends TestCase
{
    public function testParsesStandardAndPrefixedSemVer(): void
    {
        $v = Version::parse('v2.14.3-rc.2+sha.9f8a1b');
        $this->assertSame(2, $v->major);
        $this->assertSame(14, $v->minor);
        $this->assertSame(3, $v->patch);
        $this->assertSame(['rc', '2'], $v->preRelease);
        $this->assertSame(['sha', '9f8a1b'], $v->build);
        $this->assertSame('2.14.3', $v->core);
        $this->assertSame('rc.2', $v->preReleaseString);
        $this->assertSame('sha.9f8a1b', $v->buildString);
        $this->assertSame('2.14.3-rc.2+sha.9f8a1b', $v->normalized);
        $this->assertTrue($v->isPreRelease);
        $this->assertFalse($v->isStable);
        $this->assertSame(Stability::RC, $v->stability);
    }

    public function testSemVer2Section11PrecedenceChain(): void
    {
        // Canonical SemVer 2.0.0 Section 11 precedence example
        $ordered = [
            '1.0.0-alpha',
            '1.0.0-alpha.1',
            '1.0.0-alpha.beta',
            '1.0.0-beta',
            '1.0.0-beta.2',
            '1.0.0-beta.11',
            '1.0.0-rc.1',
            '1.0.0',
            '1.0.1',
            '1.1.0',
            '2.0.0',
        ];

        for ($i = 0; $i < count($ordered) - 1; $i++) {
            $a = Version::parse($ordered[$i]);
            $b = Version::parse($ordered[$i + 1]);
            $this->assertTrue($a->isLessThan($b), "{$a} should be < {$b}");
            $this->assertTrue($b->isGreaterThan($a), "{$b} should be > {$a}");
        }
    }

    public function testBuildMetadataIgnoredInPrecedence(): void
    {
        $a = Version::parse('1.0.0+20130313144700');
        $b = Version::parse('1.0.0+exp.sha.5114f85');
        $c = Version::parse('1.0.0');

        $this->assertTrue($a->equals($b));
        $this->assertTrue($a->equals($c));
        $this->assertSame(0, $a->compareTo($b));
        $this->assertSame('1.0.0', $a->withoutBuild()->normalized);
    }

    public function testRejectsInvalidSemVerStrings(): void
    {
        $invalid = [
            '',
            '1.0',
            '01.2.3',
            '1.02.3',
            '1.2.03',
            '1.2.3-01',
            '1.2.3-',
            '1.2.3+',
            '1.2.3.4',
            'not-a-version',
            '-1.0.0',
        ];

        foreach ($invalid as $bad) {
            $this->assertThrows(InvalidVersionException::class, static fn() => Version::parse($bad), "Should reject '{$bad}'");
            $this->assertNull(Version::tryParse($bad));
        }
    }

    public function testBumpHelpersAndStabilityClassification(): void
    {
        $v = Version::parse('1.4.9-beta.3');
        $this->assertSame(Stability::Beta, $v->stability);
        $this->assertSame('1.4.10', $v->nextPatch()->normalized);
        $this->assertSame('1.5.0', $v->nextMinor()->normalized);
        $this->assertSame('2.0.0', $v->nextMajor()->normalized);
        $this->assertSame('1.4.9', $v->withoutPreRelease()->normalized);
        $this->assertTrue($v->withoutPreRelease()->isStable);
        $this->assertSame(Stability::Alpha, Version::parse('1.0.0-alpha.1')->stability);
        $this->assertSame(Stability::Dev, Version::parse('1.0.0-nightly.1')->stability);
    }

    public function testLargeNumericPreReleaseComparisonWithoutIntOverflow(): void
    {
        $a = Version::parse('1.0.0-202612171200001111111111');
        $b = Version::parse('1.0.0-202612171200001111111112');
        $this->assertTrue($a->isLessThan($b));
    }
}
