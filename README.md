# ⚡ LockWire

[![PHP 8.4+](https://img.shields.io/badge/PHP-8.4%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/releases/8.4/en.php)
[![CI](https://img.shields.io/github/actions/workflow/status/mrhamidrezam/lockwire/ci.yml?style=flat-square&label=CI)](https://github.com/mrhamidrezam/lockwire/actions/workflows/ci.yml)
[![Zero Dependencies](https://img.shields.io/badge/dependencies-0-10b981?style=flat-square)](composer.json)
[![License: MIT](https://img.shields.io/badge/license-MIT-0ea5e9?style=flat-square)](LICENSE)

**Zero-dependency SemVer 2.0.0 engine, exact constraint interval algebra, backtracking SAT dependency solver, conflict explainer, and lockfile diff auditor for PHP 8.4+.**

Built from first principles in pure PHP 8.4+ (leveraging property hooks, asymmetric visibility, backed enums, and `array_any`/`array_all`/`array_find`), LockWire turns version constraints into a closed Boolean interval algebra and resolves multi-package dependency graphs with deterministic backtracking, conflict diagnostics, and Mermaid/ASCII visualization.

---

## Architecture

```mermaid
flowchart LR
    V["SemVer 2.0.0 Parser<br/>(Version + Stability)"]
    P["Constraint Compiler<br/>(^, ~, *, -, ||, !=)"]
    A["Canonical Interval Algebra<br/>(ConstraintSet: ∩, ∪, c, ⊆)"]
    S["Backtracking SAT Solver<br/>(MRV + Propagation + Conflicts)"]
    D["Lockfile Diff Auditor<br/>(SemVer Risk Classification)"]
    E["Visual Exporters<br/>(Unicode Tree & Mermaid)"]
    C["Zero-Dependency CLI<br/>(bin/lockwire)"]

    V --> A
    P --> A
    A --> S
    S --> D
    S --> E
    D --> E
    A --> C
    S --> C
    D --> C
    E --> C
```

---

## Core Capabilities

- **Strict SemVer 2.0.0 (`LockWire\SemVer\Version`)**: Exact Section 11 precedence comparison (including arbitrarily large numeric pre-release identifiers without integer overflow), build metadata preservation & precedence exclusion, stability classification (`Stable`, `RC`, `Beta`, `Alpha`, `Dev`), and `nextPatch()` / `nextMinor()` / `nextMajor()` helpers.
- **Full Composer / NPM Constraint Compiler (`ConstraintParser`)**: Compiles caret (`^1.2.3`, `^0.2.3`, `^0.0.3`), tilde (`~1.2.3`, `~1.2`), wildcards (`1.*`, `1.2.x`), hyphen ranges (`1.2 - 2.3.4`), comparators (`>=`, `<=`, `!=`, `=`, `>`, `<`), intersections (`,`, whitespace), and unions (`||`, `|`) with pre-release safety guarantees (`^1.2` never accidentally matches `2.0.0-alpha.1`).
- **Closed Boolean Interval Algebra (`ConstraintSet`)**: Every constraint compiles to a sorted, disjoint, normalized list of `VersionInterval`s supporting exact `intersect()`, `union()`, `complement()`, `difference()`, `isSubsetOf()`, `isSupersetOf()`, `isDisjointWith()`, and semantic `equals()` (e.g. `^1.0 ≡ 1.*`).
- **Backtracking Dependency Resolver (`DependencySolver`)**: Forward-checking constraint propagation with Minimum Remaining Values (MRV) variable ordering, `Highest` vs `Lowest` (CI compatibility floor) strategies, mutual `conflicts` enforcement, safe circular dependency resolution, deprecation & stability filtering, configurable backtrack budgets (`SolverLimitException`), and structured `ConflictReason` traces.
- **Lockfile Diff Auditor (`LockDiff`)**: Compares two lock snapshots (or `ResolutionResult`s) and classifies `Added`, `Removed`, `MajorUpgrade`, `MinorUpgrade`, `PatchUpgrade`, `PreReleaseChange`, `Downgrade`, and `Unchanged` with automatic breaking-change detection (including `0.x` minor bumps).
- **Visual Exporters & CLI**: Renders Unicode dependency trees with `(*cycle*)` markers (`TreeExporter`), Mermaid flowcharts (`MermaidExporter`), and ships with a standalone executable `bin/lockwire`.

---

## Installation

Requires **PHP 8.4 or 8.5** with zero external dependencies.

```bash
composer require mrhamidrezam/lockwire
```

Or clone and use directly via the built-in PSR-4 autoloader:

```php
require_once __DIR__ . '/src/autoload.php';
```

---

## Quick Start

### 1. SemVer 2.0.0 & Exact Interval Algebra

```php
<?php

declare(strict_types=1);

use LockWire\LockWire;

$v = LockWire::version('v2.4.0-rc.1+sha.9f8a1b');
echo $v->normalized;       // "2.4.0-rc.1+sha.9f8a1b"
echo $v->stability->value; // "rc"

$a = LockWire::constraint('^1.2');
$b = LockWire::constraint('>=1.5.0 <3.0.0, !=1.7.2');

echo $a->intersect($b)->canonical; // ">=1.5.0 <1.7.2 || >1.7.2 <2.0.0"
echo $a->complement()->canonical;  // "<1.2.0 || >=2.0.0"

var_dump(LockWire::constraint('^1.4')->isSubsetOf($a));            // bool(true)
var_dump(LockWire::constraint('^1.0')->equals(LockWire::constraint('1.*'))); // bool(true)
```

### 2. Backtracking Dependency Resolution & Conflict Tracing

```php
<?php

declare(strict_types=1);

use LockWire\LockWire;
use LockWire\Solver\PackageRegistry;
use LockWire\Solver\ResolutionStrategy;
use LockWire\Solver\SolverOptions;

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

if ($result->isSuccess) {
    echo LockWire::toTree($result, 'payment-gateway');
    // Backtracks acme/http from 2.4.0 -> 2.3.1 to lock acme/logger@1.9.4
} else {
    echo $result->formatConflicts();
}

// Resolve minimum compatible versions for CI `--prefer-lowest` checks:
$lowest = LockWire::resolve(
    $registry,
    ['acme/http' => '^2.0', 'acme/telemetry' => '^1.0'],
    new SolverOptions(strategy: ResolutionStrategy::Lowest),
);
```

### 3. Lockfile Diff & Breaking Change Audit

```php
<?php

declare(strict_types=1);

use LockWire\LockWire;

$diff = LockWire::diff(
    ['acme/stream' => '1.5.0', 'acme/logger' => '1.8.0', 'acme/legacy' => '1.4.2'],
    ['acme/stream' => '2.1.0', 'acme/logger' => '1.9.4', 'acme/telemetry' => '1.4.0'],
);

echo $diff->format();
var_dump($diff->hasBreakingChanges); // bool(true) — major bump + removed package
```

---

## CLI Usage

```bash
# Parse a SemVer 2.0.0 string
php bin/lockwire parse 2.4.0-rc.1+sha.9f8a1b

# Verify a version against a constraint expression
php bin/lockwire check 1.8.2 "^1.2, !=1.5.0"

# Run exact Boolean interval algebra on constraints
php bin/lockwire algebra intersect "^1.2" ">=1.5.0 <3.0.0"
php bin/lockwire algebra complement "^1.2"
php bin/lockwire algebra subset "^1.4" ">=1.0 <2.0"
php bin/lockwire algebra equiv "^1.0" "1.*"

# Solve a manifest (highest or --lowest) and render the dependency tree
php bin/lockwire solve examples/manifest.json
php bin/lockwire solve examples/manifest.json --lowest --json

# Diagnose unsatisfiable dependency conflicts
php bin/lockwire solve examples/conflict_manifest.json

# Audit lockfile upgrades for breaking changes
php bin/lockwire diff examples/lock_before.json examples/lock_after.json

# Export a Mermaid flowchart of the resolved graph
php bin/lockwire mermaid examples/manifest.json --direction=LR
```

Example CLI output for `php bin/lockwire solve examples/manifest.json`:

```text
acme/payment-gateway
├── acme/crypto@3.2.0 (^3.0)
│   └── acme/stream@2.1.0 (^1.5 || ^2.0)
├── acme/http-client@2.3.1 (^2.0)
│   ├── acme/logger@1.9.4 (^1.8 || ^2.0)
│   └── acme/stream@2.1.0 (^1.5 || ^2.0)
└── acme/telemetry@1.4.0 (^1.2)
    ├── acme/clock@1.1.0 (^1.0)
    └── acme/logger@1.9.4 (^1.8)
```

---

## Modern PHP 8.4+ Architecture Highlights

| PHP 8.4+ Feature | Where LockWire Uses It |
| --- | --- |
| **Virtual Property Hooks (`get`)** | `Version::$isStable`, `$core`, `$normalized`; `ConstraintSet::$canonical`, `$notation`, `$isEmpty`; `ResolutionResult::$versions`, `$isSuccess`; `LockDiff::$hasBreakingChanges`, `$breakingChanges` |
| **Validating Property Hooks (`set`)** | `SolverOptions::$maxBacktracks` & `$maxConflictTraces` enforce positive invariants at assignment time |
| **Asymmetric Visibility (`public private(set)`)** | Immutable external reads across `Version`, `Bound`, `VersionInterval`, `ConstraintSet`, `PackageRelease`, `SolverMetrics`, `ResolutionResult`, and `LockDiff` |
| **Native `array_any` / `array_all` / `array_find`** | Interval matching (`ConstraintSet::matches`), release lookup (`PackageRegistry::find`), active-edge checks (`DependencySolver`), and breaking-change scanning (`LockDiff`) |
| **Backed Enums** | `Stability`, `ResolutionStrategy`, and `ChangeType` |

---

## Testing & Verification

LockWire ships with a zero-dependency test runner covering SemVer 2.0.0 Section 11 precedence, Boolean interval algebra laws (double negation, excluded middle, De Morgan's laws), backtracking SAT resolution, circular dependencies, conflict diagnostics, lockfile diffing, Mermaid/tree exporters, and end-to-end CLI execution.

```bash
php tests/run.php
```

---

## License

MIT — see [LICENSE](LICENSE).
