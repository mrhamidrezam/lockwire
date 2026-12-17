<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Constraint\ConstraintParser;
use LockWire\Exceptions\InvalidConstraintException;
use LockWire\SemVer\Version;

final class ConstraintParserTest extends TestCase
{
    public function testCaretRangesFollowExactSemVerZeroMajorSemantics(): void
    {
        $c1 = ConstraintParser::parse('^1.2.3');
        $this->assertSame('>=1.2.3 <2.0.0', $c1->canonical);
        $this->assertTrue($c1->matches(Version::parse('1.2.3')));
        $this->assertTrue($c1->matches(Version::parse('1.9.9')));
        $this->assertFalse($c1->matches(Version::parse('1.2.2')));
        $this->assertFalse($c1->matches(Version::parse('2.0.0')));
        $this->assertFalse($c1->matches(Version::parse('2.0.0-alpha.1')));
        $this->assertFalse($c1->matches(Version::parse('2.0.0-alpha.1'), allowPreRelease: true));

        $c02 = ConstraintParser::parse('^0.2.3');
        $this->assertSame('>=0.2.3 <0.3.0', $c02->canonical);
        $this->assertTrue($c02->matches(Version::parse('0.2.9')));
        $this->assertFalse($c02->matches(Version::parse('0.3.0')));

        $c003 = ConstraintParser::parse('^0.0.3');
        $this->assertSame('>=0.0.3 <0.0.4', $c003->canonical);
        $this->assertTrue($c003->matches(Version::parse('0.0.3')));
        $this->assertFalse($c003->matches(Version::parse('0.0.4')));

        $this->assertSame('>=0.0.0 <0.1.0', ConstraintParser::parse('^0.0')->canonical);
        $this->assertSame('>=0.0.0 <1.0.0', ConstraintParser::parse('^0')->canonical);
        $this->assertSame('>=1.0.0 <2.0.0', ConstraintParser::parse('^1')->canonical);
    }

    public function testTildeRangesFollowComposerSemantics(): void
    {
        $this->assertSame('>=1.2.3 <1.3.0', ConstraintParser::parse('~1.2.3')->canonical);
        $this->assertSame('>=1.2.0 <2.0.0', ConstraintParser::parse('~1.2')->canonical);
        $this->assertSame('>=1.0.0 <2.0.0', ConstraintParser::parse('~1')->canonical);
        $this->assertSame('>=0.2.3 <0.3.0', ConstraintParser::parse('~0.2.3')->canonical);
    }

    public function testWildcardsAndHyphenRanges(): void
    {
        $this->assertTrue(ConstraintParser::parse('*')->isUnbounded);
        $this->assertSame('>=1.0.0 <2.0.0', ConstraintParser::parse('1.*')->canonical);
        $this->assertSame('>=1.2.0 <1.3.0', ConstraintParser::parse('1.2.*')->canonical);
        $this->assertSame('>=1.2.0 <1.3.0', ConstraintParser::parse('1.2.x')->canonical);

        $h1 = ConstraintParser::parse('1.2 - 2.3.4');
        $this->assertSame('>=1.2.0 <=2.3.4', $h1->canonical);
        $this->assertTrue($h1->matches(Version::parse('1.2.0')));
        $this->assertTrue($h1->matches(Version::parse('2.3.4')));
        $this->assertFalse($h1->matches(Version::parse('2.3.5')));

        $h2 = ConstraintParser::parse('1.0 - 2.3');
        $this->assertSame('>=1.0.0 <2.4.0', $h2->canonical);
    }

    public function testCompoundAndOrExclusions(): void
    {
        $c = ConstraintParser::parse('^1.0, !=1.3.0 || ^2.2');
        $this->assertTrue($c->matches(Version::parse('1.2.9')));
        $this->assertFalse($c->matches(Version::parse('1.3.0')));
        $this->assertTrue($c->matches(Version::parse('1.3.1')));
        $this->assertFalse($c->matches(Version::parse('2.1.9')));
        $this->assertTrue($c->matches(Version::parse('2.4.0')));
    }

    public function testPreReleaseSafetyRules(): void
    {
        $c = ConstraintParser::parse('^1.2.3-alpha.1');
        $this->assertTrue($c->matches(Version::parse('1.2.3-alpha.1')));
        $this->assertTrue($c->matches(Version::parse('1.2.3-beta.2')));
        $this->assertTrue($c->matches(Version::parse('1.2.3')));
        $this->assertTrue($c->matches(Version::parse('1.5.0')));
        // Different core pre-release is excluded unless allowPreRelease is true
        $this->assertFalse($c->matches(Version::parse('1.4.0-rc.1'), allowPreRelease: false));
        $this->assertTrue($c->matches(Version::parse('1.4.0-rc.1'), allowPreRelease: true));
        // Upper bound major pre-release is ALWAYS excluded
        $this->assertFalse($c->matches(Version::parse('2.0.0-alpha.1'), allowPreRelease: true));

        // Pre-release containing '.x' must not be confused with wildcard
        $xPre = ConstraintParser::parse('=1.0.0-alpha.x');
        $this->assertTrue($xPre->matches(Version::parse('1.0.0-alpha.x')));
    }

    public function testPartialComparatorsAndVPrefixes(): void
    {
        $this->assertSame('>=1.3.0', ConstraintParser::parse('>1.2')->canonical);
        $this->assertSame('<1.3.0', ConstraintParser::parse('<=1.2')->canonical);
        $this->assertSame('<1.2.0 || >=1.3.0', ConstraintParser::parse('!=1.2')->canonical);
        $this->assertSame('>=1.2.0 <1.3.0', ConstraintParser::parse('=1.2')->canonical);
        $this->assertSame('>=1.2.3 <2.0.0', ConstraintParser::parse('^v1.2.3')->canonical);
        $this->assertSame('>=2.0.0', ConstraintParser::parse('>= v2.0')->canonical);
    }

    public function testRejectsInvalidConstraints(): void
    {
        $bad = ['', '|| ^1.0', '^1.0 ||', '>>1.0.0', 'abc', '>=1.*'];
        foreach ($bad as $expr) {
            $this->assertThrows(
                InvalidConstraintException::class,
                static fn() => ConstraintParser::parse($expr),
                "Should reject '{$expr}'",
            );
        }
    }
}
