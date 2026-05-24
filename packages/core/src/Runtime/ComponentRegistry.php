<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime;

/**
 * Maps component names to their compiled FQCN.
 *
 * Components can be registered:
 *   – Explicitly via register().
 *   – Auto-resolved via a naming convention if an auto-resolve callback is set.
 */
final class ComponentRegistry
{
    /** @var array<string, string> Maps component name to FQCN. */
    private array $map = [];

    /** @var \Closure(string): (?string)|null */
    private ?\Closure $autoResolver = null;

    // -----------------------------------------------------------------------
    // Registration
    // -----------------------------------------------------------------------

    /** Explicitly map a component name to a compiled class FQCN. */
    public function register(string $name, string $fqcn): void
    {
        $this->map[$name] = $fqcn;
    }

    /**
     * Set an auto-resolver callback invoked when a name is not explicitly mapped.
     * The callback receives the component name and returns the FQCN or null.
     *
     * @param callable(string): (?string) $resolver
     */
    public function setAutoResolver(callable $resolver): void
    {
        $this->autoResolver = \Closure::fromCallable($resolver);
    }

    // -----------------------------------------------------------------------
    // Resolution
    // -----------------------------------------------------------------------

    /**
     * Resolve a component name to its FQCN.
     *
     * @throws \RuntimeException if the component cannot be resolved.
     */
    public function resolve(string $name): string
    {
        if (isset($this->map[$name])) {
            return $this->map[$name];
        }

        if ($this->autoResolver !== null) {
            $fqcn = ($this->autoResolver)($name);
            if ($fqcn !== null) {
                return $fqcn;
            }
        }

        throw new \RuntimeException("Component '{$name}' is not registered.");
    }

    /** True if the component name can be resolved. */
    public function has(string $name): bool
    {
        if (isset($this->map[$name])) {
            return true;
        }

        if ($this->autoResolver !== null) {
            return ($this->autoResolver)($name) !== null;
        }

        return false;
    }
}
