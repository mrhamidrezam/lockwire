<?php

declare(strict_types=1);

namespace LockWire\Solver;

enum ResolutionStrategy: string
{
    case Highest = 'highest';
    case Lowest = 'lowest';
}
