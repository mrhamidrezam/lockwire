<?php

declare(strict_types=1);

namespace LockWire\Tests;

use AssertionError;
use Throwable;

abstract class TestCase
{
    public private(set) int $assertions = 0;

    protected function assertTrue(bool $condition, string $message = 'Expected true'): void
    {
        $this->assertions++;
        if (!$condition) {
            throw new AssertionError($message);
        }
    }

    protected function assertFalse(bool $condition, string $message = 'Expected false'): void
    {
        $this->assertions++;
        if ($condition) {
            throw new AssertionError($message);
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            $prefix = $message !== '' ? "{$message}: " : '';
            throw new AssertionError(
                $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    protected function assertCount(int $expected, array $actual, string $message = ''): void
    {
        $this->assertSame($expected, count($actual), $message !== '' ? $message : 'Array count mismatch');
    }

    protected function assertNull(mixed $actual, string $message = 'Expected null'): void
    {
        $this->assertSame(null, $actual, $message);
    }

    protected function assertNotNull(mixed $actual, string $message = 'Expected non-null'): void
    {
        $this->assertions++;
        if ($actual === null) {
            throw new AssertionError($message);
        }
    }

    protected function assertStringContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            $prefix = $message !== '' ? "{$message}: " : '';
            throw new AssertionError("{$prefix}Expected string to contain '{$needle}', got:\n{$haystack}");
        }
    }

    /**
     * @param class-string<Throwable> $exceptionClass
     */
    protected function assertThrows(string $exceptionClass, callable $fn, string $message = ''): Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return $e;
            }
            throw new AssertionError(
                "Expected exception {$exceptionClass}, caught " . $e::class . ": {$e->getMessage()}"
            );
        }

        $prefix = $message !== '' ? "{$message}: " : '';
        throw new AssertionError("{$prefix}Expected exception {$exceptionClass} was not thrown.");
    }
}
