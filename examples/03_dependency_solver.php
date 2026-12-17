<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use LockWire\LockWire;
use LockWire\Solver\PackageRegistry;
use LockWire\Solver\ResolutionStrategy;
use LockWire\Solver\SolverOptions;

$manifest = json_decode((string) file_get_contents(__DIR__ . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$registry = PackageRegistry::fromArray($manifest);

echo "=== Prefer Highest ===\n";
$highest = LockWire::resolve($registry, $manifest['require']);
echo LockWire::toTree($highest, $manifest['name']) . "\n";
echo "States visited: {$highest->metrics->statesVisited}, Backtracks: {$highest->metrics->backtracks}\n\n";

echo "=== Prefer Lowest (CI compatibility floor) ===\n";
$lowest = LockWire::resolve(
    $registry,
    $manifest['require'],
    new SolverOptions(strategy: ResolutionStrategy::Lowest),
);
echo LockWire::toTree($lowest, $manifest['name']) . "\n";
