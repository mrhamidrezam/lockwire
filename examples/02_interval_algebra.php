<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';

use LockWire\LockWire;

$apiV1 = LockWire::constraint('^1.2');
$securityFloor = LockWire::constraint('>=1.5.0 <3.0.0, !=1.7.2');

$intersection = $apiV1->intersect($securityFloor);
$union = $apiV1->union($securityFloor);
$complement = $apiV1->complement();

echo "A (API v1):          {$apiV1->notation}\n";
echo "B (Security floor):  {$securityFloor->notation}\n";
echo "A ∩ B:               {$intersection->canonical}\n";
echo "A ∪ B:               {$union->canonical}\n";
echo "Aᶜ (Complement):     {$complement->canonical}\n";
echo "Is ^1.5 ⊆ ^1.2?      " . (LockWire::constraint('^1.5')->isSubsetOf($apiV1) ? 'true' : 'false') . "\n";
echo "Is ^1.0 ≡ 1.*?       " . (LockWire::constraint('^1.0')->equals(LockWire::constraint('1.*')) ? 'true' : 'false') . "\n";
