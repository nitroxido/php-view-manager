<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime;

/**
 * Scoped data stack for template rendering.
 *
 * Each call to push() creates a new frame. Variable lookup walks frames from
 * the top down, making child data shadow parent data without mutating it.
 *
 * Dot-path syntax: $ctx->get('user.name') traverses nested arrays/objects.
 */
final class ContextStack
{
    /** @var array<int, array<string, mixed>> */
    private array $frames = [];

    // -----------------------------------------------------------------------
    // Stack operations
    // -----------------------------------------------------------------------

    /** Push a new data frame onto the stack. */
    public function push(array $data): void
    {
        $this->frames[] = $data;
    }

    /** Pop the most recently pushed frame. */
    public function pop(): void
    {
        array_pop($this->frames);
    }

    /** Current stack depth. */
    public function depth(): int
    {
        return count($this->frames);
    }

    // -----------------------------------------------------------------------
    // Data retrieval
    // -----------------------------------------------------------------------

    /**
     * Look up a key (or dot-path) in the stack, searching from top to bottom.
     * Returns $default if not found.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        foreach (array_reverse($this->frames) as $frame) {
            $value = $this->dotGet($frame, $key);
            if ($value !== null) {
                return $value;
            }
        }

        return $default;
    }

    /**
     * Return the merged flattened view of the entire stack (shallowest wins),
     * suitable for extract()ing into template scope.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $merged = [];
        foreach ($this->frames as $frame) {
            $merged = array_merge($merged, $frame);
        }
        return $merged;
    }

    // -----------------------------------------------------------------------
    // Dot-path traversal
    // -----------------------------------------------------------------------

    private function dotGet(array $data, string $key): mixed
    {
        if (!str_contains($key, '.')) {
            return $data[$key] ?? null;
        }

        $segments = explode('.', $key);
        $cursor   = $data;

        foreach ($segments as $segment) {
            if (is_array($cursor) && array_key_exists($segment, $cursor)) {
                $cursor = $cursor[$segment];
            } elseif (is_object($cursor) && isset($cursor->{$segment})) {
                $cursor = $cursor->{$segment};
            } else {
                return null;
            }
        }

        return $cursor;
    }
}
