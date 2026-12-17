<?php

declare(strict_types=1);

namespace LockWire\Tests;

use LockWire\Exceptions\LockWireException;
use LockWire\Exceptions\SolverLimitException;
use LockWire\LockWire;
use LockWire\SemVer\Stability;
use LockWire\Solver\DependencySolver;
use LockWire\Solver\PackageRegistry;
use LockWire\Solver\ResolutionStrategy;
use LockWire\Solver\SolverOptions;

final class DependencySolverTest extends TestCase
{
    public function testResolvesDiamondWithBacktracking(): void
    {
        $registry = (new PackageRegistry())
            ->register('acme/http', '2.4.0', ['acme/logger' => '^2.0'])
            ->register('acme/http', '2.3.1', ['acme/logger' => '^1.8 || ^2.0'])
            ->register('acme/telemetry', '1.4.0', ['acme/logger' => '^1.8'])
            ->register('acme/logger', '2.0.0')
            ->register('acme/logger', '1.9.4')
            ->register('acme/logger', '1.8.0');

        $result = LockWire::resolve($registry, [
            'acme/http' => '^2.0',
            'acme/telemetry' => '^1.0',
        ]);

        $this->assertTrue($result->isSuccess);
        $this->assertFalse($result->hasConflicts);
        $this->assertSame(3, $result->packageCount);
        $this->assertSame('2.3.1', $result->versionOf('acme/http')?->normalized);
        $this->assertSame('1.4.0', $result->versionOf('acme/telemetry')?->normalized);
        $this->assertSame('1.9.4', $result->versionOf('acme/logger')?->normalized);
    }

    public function testPreferLowestStrategySelectsMinimumCompatibleVersions(): void
    {
        $registry = (new PackageRegistry())
            ->register('app/core', '1.0.0', ['app/util' => '^1.0'])
            ->register('app/core', '1.5.0', ['app/util' => '^1.2'])
            ->register('app/util', '1.0.0')
            ->register('app/util', '1.2.0')
            ->register('app/util', '1.9.0');

        $lowest = LockWire::resolve(
            $registry,
            ['app/core' => '^1.0'],
            new SolverOptions(strategy: ResolutionStrategy::Lowest),
        );

        $this->assertTrue($lowest->isSuccess);
        $this->assertSame('1.0.0', $lowest->versionOf('app/core')?->normalized);
        $this->assertSame('1.0.0', $lowest->versionOf('app/util')?->normalized);

        $highest = LockWire::resolve(
            $registry,
            ['app/core' => '^1.0'],
            new SolverOptions(strategy: ResolutionStrategy::Highest),
        );

        $this->assertTrue($highest->isSuccess);
        $this->assertSame('1.5.0', $highest->versionOf('app/core')?->normalized);
        $this->assertSame('1.9.0', $highest->versionOf('app/util')?->normalized);
    }

    public function testReportsDetailedConflictExplanationOnUnsatisfiableGraph(): void
    {
        $registry = (new PackageRegistry())
            ->register('acme/router', '2.0.0', ['acme/psr' => '^2.0'])
            ->register('acme/auth', '1.0.0', ['acme/psr' => '^1.0'])
            ->register('acme/psr', '2.0.0')
            ->register('acme/psr', '1.2.0');

        $result = LockWire::resolve($registry, [
            'acme/router' => '^2.0',
            'acme/auth' => '^1.0',
        ]);

        $this->assertFalse($result->isSuccess);
        $this->assertTrue($result->hasConflicts);
        $this->assertTrue(count($result->conflicts) >= 1);
        $this->assertStringContains('acme/psr', $result->formatConflicts());
    }

    public function testHandlesMutualConflictRules(): void
    {
        $registry = (new PackageRegistry())
            ->register('pkg/a', '2.0.0', conflicts: ['pkg/b' => '^1.0'])
            ->register('pkg/a', '1.5.0')
            ->register('pkg/b', '1.2.0');

        // pkg/a@2.0.0 conflicts with pkg/b@^1.0, so solver must backtrack to pkg/a@1.5.0
        $result = LockWire::resolve($registry, [
            'pkg/a' => '^1.0 || ^2.0',
            'pkg/b' => '^1.0',
        ]);

        $this->assertTrue($result->isSuccess);
        $this->assertSame('1.5.0', $result->versionOf('pkg/a')?->normalized);
        $this->assertSame('1.2.0', $result->versionOf('pkg/b')?->normalized);
    }

    public function testHandlesSafeCircularDependenciesWithoutInfiniteLoop(): void
    {
        $registry = (new PackageRegistry())
            ->register('cycle/a', '1.0.0', ['cycle/b' => '^1.0'])
            ->register('cycle/b', '1.2.0', ['cycle/a' => '^1.0']);

        $result = LockWire::resolve($registry, ['cycle/a' => '^1.0']);

        $this->assertTrue($result->isSuccess);
        $this->assertSame('1.0.0', $result->versionOf('cycle/a')?->normalized);
        $this->assertSame('1.2.0', $result->versionOf('cycle/b')?->normalized);
    }

    public function testRespectsDeprecatedAndStabilityOptions(): void
    {
        $registry = (new PackageRegistry())
            ->register('lib/cache', '2.0.0-beta.1')
            ->register('lib/cache', '1.5.0', deprecated: true, deprecationMessage: 'Use 1.4.x')
            ->register('lib/cache', '1.4.2');

        $noDeprecated = LockWire::resolve(
            $registry,
            ['lib/cache' => '^1.0'],
            new SolverOptions(allowDeprecated: false),
        );
        $this->assertTrue($noDeprecated->isSuccess);
        $this->assertSame('1.4.2', $noDeprecated->versionOf('lib/cache')?->normalized);

        $betaAllowed = LockWire::resolve(
            $registry,
            ['lib/cache' => '>=1.0.0'],
            new SolverOptions(minimumStability: Stability::Beta),
        );
        $this->assertTrue($betaAllowed->isSuccess);
        $this->assertSame('2.0.0-beta.1', $betaAllowed->versionOf('lib/cache')?->normalized);
    }

    public function testDeepTransitiveBacktrackingAndEdgeCases(): void
    {
        $registry = (new PackageRegistry())
            ->register('app/a', '2.0.0', ['app/b' => '^2.0'])
            ->register('app/a', '1.0.0', ['app/b' => '^1.0'])
            ->register('app/b', '2.0.0', ['app/c' => '^2.0'])
            ->register('app/b', '1.0.0', ['app/c' => '^1.0'])
            ->register('app/c', '2.0.0', ['app/d' => '^2.0'])
            ->register('app/c', '1.0.0', ['app/d' => '^1.0'])
            ->register('app/d', '1.5.0')
            ->register('self/bad', '1.0.0', ['self/bad' => '^2.0'])
            ->register('pre/pkg', '2.0.0-rc.1');

        // app/d only has 1.5.0, forcing backtracking all the way back to app/a@1.0.0
        $res = LockWire::resolve($registry, ['app/a' => '^1.0 || ^2.0']);
        $this->assertTrue($res->isSuccess);
        $this->assertSame('1.0.0', $res->versionOf('app/a')?->normalized);
        $this->assertSame('1.0.0', $res->versionOf('app/b')?->normalized);
        $this->assertSame('1.0.0', $res->versionOf('app/c')?->normalized);
        $this->assertSame('1.5.0', $res->versionOf('app/d')?->normalized);

        // Empty root resolves cleanly
        $empty = LockWire::resolve($registry, []);
        $this->assertTrue($empty->isSuccess);
        $this->assertSame(0, $empty->packageCount);

        // Impossible self-dependency fails cleanly
        $selfBad = LockWire::resolve($registry, ['self/bad' => '^1.0']);
        $this->assertFalse($selfBad->isSuccess);

        // Explicit pre-release root constraint opts in even when minimumStability is Stable
        $explicitPre = LockWire::resolve($registry, ['pre/pkg' => '^2.0.0-alpha.1']);
        $this->assertTrue($explicitPre->isSuccess);
        $this->assertSame('2.0.0-rc.1', $explicitPre->versionOf('pre/pkg')?->normalized);
    }

    public function testEnforcesBacktrackLimitAndValidatingOptionHooks(): void
    {
        $this->assertThrows(
            LockWireException::class,
            static fn() => new SolverOptions(maxBacktracks: 0),
        );

        // Build a small unsolvable graph that forces multiple backtracks
        $registry = new PackageRegistry();
        for ($i = 1; $i <= 6; $i++) {
            $registry->register('p/a', "1.{$i}.0", ['p/b' => '^1.0']);
            $registry->register('p/b', "1.{$i}.0", ['p/c' => '^2.0']);
        }
        $registry->register('p/c', '1.0.0');

        $solver = new DependencySolver($registry, new SolverOptions(maxBacktracks: 2));
        $this->assertThrows(
            SolverLimitException::class,
            static fn() => $solver->resolve(['p/a' => '^1.0', 'p/c' => '^1.0']),
        );
    }
}
