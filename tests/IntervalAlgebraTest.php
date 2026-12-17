<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Constraint\ConstraintParser;
use LockWire\Constraint\ConstraintSet;
use LockWire\SemVer\Version;

final class IntervalAlgebraTest extends TestCase
{
    public function testIntersectionUnionAndDifference(): void
    {
        $a = ConstraintParser::parse('^1.2'); // [1.2.0, 2.0.0)
        $b = ConstraintParser::parse('>=1.5.0 <3.0.0'); // [1.5.0, 3.0.0)

        $inter = $a->intersect($b);
        $this->assertSame('>=1.5.0 <2.0.0', $inter->canonical);

        $union = $a->union($b);
        $this->assertSame('>=1.2.0 <3.0.0', $union->canonical);

        $diff = $a->difference($b);
        $this->assertSame('>=1.2.0 <1.5.0', $diff->canonical);
    }

    public function testBooleanAlgebraLawsComplementAndDoubleNegation(): void
    {
        $expressions = [
            '^1.2.3',
            '>=1.0.0 <2.0.0 || >=3.0.0 <4.0.0',
            '!=1.5.0',
            '=2.0.0',
            '*',
            '>=2.0.0 <1.0.0',
        ];

        foreach ($expressions as $expr) {
            $set = ConstraintParser::parse($expr);
            $comp = $set->complement();

            // Double negation: (A^c)^c == A
            $this->assertTrue($comp->complement()->equals($set), "Double negation failed for '{$expr}'");
            // Excluded middle: A U A^c == *
            $this->assertTrue($set->union($comp)->isUnbounded, "Excluded middle failed for '{$expr}'");
            // Contradiction: A ∩ A^c == ∅
            $this->assertTrue($set->intersect($comp)->isEmpty, "Contradiction law failed for '{$expr}'");
        }
    }

    public function testDeMorganLaws(): void
    {
        $a = ConstraintParser::parse('^1.0 || ^3.0');
        $b = ConstraintParser::parse('>=1.5.0 <3.5.0, !=2.0.0');

        // (A U B)^c == A^c ∩ B^c
        $lhs1 = $a->union($b)->complement();
        $rhs1 = $a->complement()->intersect($b->complement());
        $this->assertTrue($lhs1->equals($rhs1));

        // (A ∩ B)^c == A^c U B^c
        $lhs2 = $a->intersect($b)->complement();
        $rhs2 = $a->complement()->union($b->complement());
        $this->assertTrue($lhs2->equals($rhs2));
    }

    public function testSubsetDisjointAndEquivalence(): void
    {
        $narrow = ConstraintParser::parse('^1.4.0');
        $wide = ConstraintParser::parse('>=1.0.0 <2.0.0');
        $disjoint = ConstraintParser::parse('^2.0');

        $this->assertTrue($narrow->isSubsetOf($wide));
        $this->assertTrue($wide->isSupersetOf($narrow));
        $this->assertFalse($wide->isSubsetOf($narrow));

        $this->assertTrue($narrow->isDisjointWith($disjoint));
        $this->assertFalse($narrow->isDisjointWith($wide));

        // Semantic equivalence across different syntaxes
        $this->assertTrue(ConstraintParser::parse('^1.0.0')->equals(ConstraintParser::parse('1.*')));
        $this->assertTrue(ConstraintParser::parse('~1.2.0')->equals(ConstraintParser::parse('1.2.*')));
        $this->assertTrue(ConstraintParser::parse('>=1.0.0 <1.5.0 || >=1.5.0 <2.0.0')->equals(ConstraintParser::parse('^1.0')));

        // Hole preservation & healing
        $hole = ConstraintParser::parse('!=1.5.0');
        $this->assertSame(2, $hole->intervalCount);
        $this->assertTrue($hole->union(ConstraintParser::parse('=1.5.0'))->isUnbounded);
    }

    public function testHighestLowestAndFilterHelpers(): void
    {
        $versions = array_map(
            static fn(string $v): Version => Version::parse($v),
            ['0.9.0', '1.0.0', '1.3.5', '1.9.0', '2.0.0-alpha.1', '2.0.0'],
        );

        $c = ConstraintParser::parse('^1.0');
        $this->assertSame('1.9.0', $c->highestMatching($versions)?->normalized);
        $this->assertSame('1.0.0', $c->lowestMatching($versions)?->normalized);
        $this->assertCount(3, $c->filter($versions));
        $this->assertNull(ConstraintSet::empty()->highestMatching($versions));
    }
}
