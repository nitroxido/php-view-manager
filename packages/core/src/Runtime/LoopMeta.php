<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime;

/**
 * Metadata about the current loop iteration, injected as $loop in @foreach.
 *
 * PHP 8.4 readonly class with property hooks for convenience accessors.
 */
final class LoopMeta
{
    public readonly bool $first;
    public readonly bool $last;
    public readonly int  $iteration;

    public function __construct(
        public readonly int      $index,
        public readonly int      $count,
        public readonly ?LoopMeta $parent,
        public readonly int      $depth = 1,
    ) {
        $this->iteration = $index + 1;
        $this->first     = $index === 0;
        $this->last      = $index === $count - 1;
    }

    /** Remaining items after the current one. */
    public function remaining(): int
    {
        return $this->count - $this->iteration;
    }

    /** True if the current index is even (0-based). */
    public function even(): bool
    {
        return $this->index % 2 === 0;
    }

    /** True if the current index is odd (0-based). */
    public function odd(): bool
    {
        return $this->index % 2 !== 0;
    }
}
