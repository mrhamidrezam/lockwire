<?php

declare(strict_types=1);

namespace LockWire\Solver;

use LockWire\Constraint\ConstraintParser;
use LockWire\Constraint\ConstraintSet;
use LockWire\SemVer\Version;
use Stringable;

/**
 * Represents a single published release of a package with its dependencies and conflict rules.
 */
final class PackageRelease implements Stringable
{
    /** @var array<string, ConstraintSet> */
    public private(set) array $dependencies = [];

    /** @var array<string, string> */
    public private(set) array $rawDependencies = [];

    /** @var array<string, ConstraintSet> */
    public private(set) array $conflicts = [];

    /** @var array<string, string> */
    public private(set) array $rawConflicts = [];

    public string $identifier {
        get => "{$this->name}@{$this->version->normalized}";
    }

    /**
     * @param array<string, string|ConstraintSet> $dependencies
     * @param array<string, string|ConstraintSet> $conflicts
     */
    public function __construct(
        public private(set) string $name,
        public private(set) Version $version,
        array $dependencies = [],
        array $conflicts = [],
        public private(set) bool $deprecated = false,
        public private(set) ?string $deprecationMessage = null,
    ) {
        foreach ($dependencies as $depName => $constraint) {
            if ($constraint instanceof ConstraintSet) {
                $this->dependencies[$depName] = $constraint;
                $this->rawDependencies[$depName] = $constraint->canonical;
            } else {
                $this->dependencies[$depName] = ConstraintParser::parse($constraint);
                $this->rawDependencies[$depName] = trim($constraint);
            }
        }

        foreach ($conflicts as $conflictName => $constraint) {
            if ($constraint instanceof ConstraintSet) {
                $this->conflicts[$conflictName] = $constraint;
                $this->rawConflicts[$conflictName] = $constraint->canonical;
            } else {
                $this->conflicts[$conflictName] = ConstraintParser::parse($constraint);
                $this->rawConflicts[$conflictName] = trim($constraint);
            }
        }
    }

    /**
     * @param array<string, string|ConstraintSet> $dependencies
     * @param array<string, string|ConstraintSet> $conflicts
     */
    public static function create(
        string $name,
        string|Version $version,
        array $dependencies = [],
        array $conflicts = [],
        bool $deprecated = false,
        ?string $deprecationMessage = null,
    ): self {
        return new self(
            $name,
            is_string($version) ? Version::parse($version) : $version,
            $dependencies,
            $conflicts,
            $deprecated,
            $deprecationMessage,
        );
    }

    public function __toString(): string
    {
        return $this->identifier;
    }
}
