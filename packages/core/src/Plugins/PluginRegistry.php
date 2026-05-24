<?php

declare(strict_types=1);

namespace PhpViewManager\Plugins;

/**
 * Registry for template filter functions and template helper functions.
 *
 * Filters:    {{ $value | upper | trim }}
 * Functions:  used via @call or direct template expression calls
 *
 * Security note: only named, whitelisted callables may be registered.
 * No eval or arbitrary code execution paths.
 */
final class PluginRegistry
{
    /** @var array<string, callable(mixed, mixed...): mixed> */
    private array $filters = [];

    /** @var array<string, callable(mixed...): mixed> */
    private array $functions = [];

    // -----------------------------------------------------------------------
    // Filters
    // -----------------------------------------------------------------------

    /**
     * Register a filter.
     *
     * A filter receives the piped value as its first argument and may receive
     * additional arguments: {{ $date | format:'Y-m-d' }}
     *
     * @param callable(mixed, mixed...): mixed $fn
     */
    public function registerFilter(string $name, callable $fn): void
    {
        $this->filters[$name] = $fn;
    }

    public function hasFilter(string $name): bool
    {
        return isset($this->filters[$name]);
    }

    /**
     * Apply a registered filter to $value.
     *
     * @throws \InvalidArgumentException if filter is unknown.
     */
    public function applyFilter(string $name, mixed $value, mixed ...$args): mixed
    {
        if (!isset($this->filters[$name])) {
            throw new \InvalidArgumentException("Unknown template filter: '{$name}'");
        }

        return ($this->filters[$name])($value, ...$args);
    }

    // -----------------------------------------------------------------------
    // Helper functions
    // -----------------------------------------------------------------------

    /**
     * Register a template helper function.
     *
     * @param callable(mixed...): mixed $fn
     */
    public function registerFunction(string $name, callable $fn): void
    {
        $this->functions[$name] = $fn;
    }

    public function hasFunction(string $name): bool
    {
        return isset($this->functions[$name]);
    }

    /**
     * Call a registered template helper function.
     *
     * @throws \InvalidArgumentException if function is unknown.
     */
    public function callFunction(string $name, mixed ...$args): mixed
    {
        if (!isset($this->functions[$name])) {
            throw new \InvalidArgumentException("Unknown template function: '{$name}'");
        }

        return ($this->functions[$name])(...$args);
    }
}
