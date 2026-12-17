<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\Exceptions\LockWireException;
use LockWire\SemVer\Version;

/**
 * In-memory catalog of package releases indexed by package name.
 */
final class PackageRegistry
{
    /** @var array<string, list<PackageRelease>> */
    private array $packages = [];

    public int $packageCount {
        get => count($this->packages);
    }

    public int $releaseCount {
        get {
            $count = 0;
            foreach ($this->packages as $releases) {
                $count += count($releases);
            }
            return $count;
        }
    }

    /** @return list<string> */
    public array $packageNames {
        get => array_keys($this->packages);
    }

    public function add(PackageRelease $release): self
    {
        $this->packages[$release->name] ??= [];

        // Replace existing exact release if re-registered
        foreach ($this->packages[$release->name] as $idx => $existing) {
            if ($existing->version->equals($release->version)) {
                $this->packages[$release->name][$idx] = $release;
                return $this;
            }
        }

        $this->packages[$release->name][] = $release;
        return $this;
    }

    /**
     * Fluent helper for registering a package version inline.
     *
     * @param array<string, string> $dependencies
     * @param array<string, string> $conflicts
     */
    public function register(
        string $name,
        string|Version $version,
        array $dependencies = [],
        array $conflicts = [],
        bool $deprecated = false,
        ?string $deprecationMessage = null,
    ): self {
        return $this->add(PackageRelease::create(
            $name,
            $version,
            $dependencies,
            $conflicts,
            $deprecated,
            $deprecationMessage,
        ));
    }

    public function has(string $name): bool
    {
        return isset($this->packages[$name]) && $this->packages[$name] !== [];
    }

    /**
     * @return list<PackageRelease>
     */
    public function getReleases(string $name, ResolutionStrategy $strategy = ResolutionStrategy::Highest): array
    {
        $releases = $this->packages[$name] ?? [];
        if ($releases === []) {
            return [];
        }

        usort($releases, static function (PackageRelease $a, PackageRelease $b) use ($strategy): int {
            $cmp = $a->version->compareTo($b->version);
            return $strategy === ResolutionStrategy::Highest ? -$cmp : $cmp;
        });

        return $releases;
    }

    public function find(string $name, string|Version $version): ?PackageRelease
    {
        $target = is_string($version) ? Version::parse($version) : $version;
        $releases = $this->packages[$name] ?? [];

        return array_find(
            $releases,
            static fn(PackageRelease $r): bool => $r->version->equals($target),
        );
    }

    /**
     * Hydrates a PackageRegistry from a declarative array (e.g. decoded manifest JSON).
     *
     * Format:
     *   "packages": {
     *     "vendor/pkg": {
     *       "1.0.0": { "require": {...}, "conflict": {...}, "deprecated": false }
     *     }
     *   }
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $registry = new self();
        $packages = $data['packages'] ?? $data;

        if (!is_array($packages)) {
            throw new LockWireException('Registry payload must contain an array of packages.');
        }

        foreach ($packages as $pkgName => $versions) {
            if (!is_string($pkgName) || !is_array($versions)) {
                throw new LockWireException("Invalid package entry in registry: '{$pkgName}'.");
            }

            foreach ($versions as $verStr => $meta) {
                if (!is_string($verStr) || !is_array($meta)) {
                    throw new LockWireException("Invalid version entry '{$verStr}' for package '{$pkgName}'.");
                }

                $deps = $meta['require'] ?? $meta['dependencies'] ?? [];
                $conflicts = $meta['conflict'] ?? $meta['conflicts'] ?? [];
                $deprecated = (bool) ($meta['deprecated'] ?? false);
                $depMsg = isset($meta['deprecationMessage']) ? (string) $meta['deprecationMessage'] : null;

                $registry->register($pkgName, $verStr, $deps, $conflicts, $deprecated, $depMsg);
            }
        }

        return $registry;
    }
}
