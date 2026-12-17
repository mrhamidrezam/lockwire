<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use LockWire\LockWire;
use LockWire\Solver\PackageRegistry;

echo "=== Conflict Diagnostics ===\n";
$conflictManifest = json_decode((string) file_get_contents(__DIR__ . '/conflict_manifest.json'), true, 512, JSON_THROW_ON_ERROR);
$result = LockWire::resolve(PackageRegistry::fromArray($conflictManifest), $conflictManifest['require']);
echo $result->formatConflicts() . "\n\n";

echo "=== Lockfile Diff Audit ===\n";
$before = json_decode((string) file_get_contents(__DIR__ . '/lock_before.json'), true, 512, JSON_THROW_ON_ERROR);
$after = json_decode((string) file_get_contents(__DIR__ . '/lock_after.json'), true, 512, JSON_THROW_ON_ERROR);

$diff = LockWire::diff($before['packages'], $after['packages']);
echo $diff->format() . "\n";
echo "\nBreaking Risk: " . ($diff->hasBreakingChanges ? 'YES' : 'NO') . "\n";
