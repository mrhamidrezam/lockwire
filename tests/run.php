#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/TestCase.php';

$testFiles = glob(__DIR__ . '/*Test.php') ?: [];
sort($testFiles);

$totalTests = 0;
$passedTests = 0;
$failedTests = 0;
$totalAssertions = 0;
$failures = [];

$startNs = hrtime(true);

echo "LockWire Test Suite (PHP " . PHP_VERSION . ")\n";
echo str_repeat('=', 60) . "\n";

foreach ($testFiles as $file) {
    require_once $file;
    $className = 'LockWire\\Tests\\' . basename($file, '.php');
    $reflection = new ReflectionClass($className);

    $methods = array_values(array_filter(
        $reflection->getMethods(ReflectionMethod::IS_PUBLIC),
        static fn(ReflectionMethod $m): bool => str_starts_with($m->getName(), 'test'),
    ));

    echo "\n[{$reflection->getShortName()}]\n";

    foreach ($methods as $method) {
        $totalTests++;
        /** @var LockWire\Tests\TestCase $instance */
        $instance = $reflection->newInstance();
        try {
            $method->invoke($instance);
            $passedTests++;
            $totalAssertions += $instance->assertions;
            echo "  PASS  {$method->getName()} ({$instance->assertions} assertions)\n";
        } catch (Throwable $e) {
            $failedTests++;
            $totalAssertions += $instance->assertions;
            $failures[] = [
                'test' => $reflection->getShortName() . '::' . $method->getName(),
                'error' => $e->getMessage(),
                'location' => basename($e->getFile()) . ':' . $e->getLine(),
            ];
            echo "  FAIL  {$method->getName()} -> {$e->getMessage()}\n";
        }
    }
}

$elapsedMs = (hrtime(true) - $startNs) / 1_000_000.0;

echo "\n" . str_repeat('=', 60) . "\n";
echo sprintf(
    "Tests: %d | Passed: %d | Failed: %d | Assertions: %d | Time: %.2f ms\n",
    $totalTests,
    $passedTests,
    $failedTests,
    $totalAssertions,
    $elapsedMs,
);

if ($failures !== []) {
    echo "\nFailures:\n";
    foreach ($failures as $failure) {
        echo "  - {$failure['test']} ({$failure['location']}): {$failure['error']}\n";
    }
    exit(1);
}

exit(0);
