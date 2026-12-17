<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use LockWire\LockWire;

$version = LockWire::version('v2.4.0-rc.1+sha.9f8a1b');
echo "Parsed:     {$version->normalized}\n";
echo "Core:       {$version->core}\n";
echo "Stability:  {$version->stability->value}\n";
echo "Next Minor: {$version->nextMinor()}\n\n";

$constraint = LockWire::constraint('^2.0, !=2.3.0 || ^3.1');
echo "Canonical:  {$constraint->canonical}\n";
echo "Intervals:  {$constraint->notation}\n";

foreach (['2.2.5', '2.3.0', '2.4.0', '3.1.2', '4.0.0'] as $candidate) {
    $ok = LockWire::satisfies($candidate, $constraint) ? 'MATCH' : 'NO';
    echo "  {$candidate} => {$ok}\n";
}
