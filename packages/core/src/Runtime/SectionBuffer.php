<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime;

/**
 * Output-buffer–based section accumulator.
 *
 * Usage pattern (generated code):
 *   $this->sections->start('content');
 *   // ... emit content ...
 *   $this->sections->end();
 *   $this->sections->get('content');
 *
 * Child templates that define @section override the parent's placeholder;
 * child sections capture first, then the layout's @yield retrieves them.
 *
 * Sections are isolated per render call via a stack reset on each top-level render.
 */
final class SectionBuffer
{
    /** @var array<string, string> Completed section buffers. */
    private array $sections = [];

    /** @var string[] Stack of currently-open section names. */
    private array $openStack = [];

    // -----------------------------------------------------------------------
    // Buffer lifecycle
    // -----------------------------------------------------------------------

    /** Begin capturing output for a named section. */
    public function start(string $name): void
    {
        $this->openStack[] = $name;
        ob_start();
    }

    /**
     * End capturing and store the accumulated output.
     * Child sections overwrite parent placeholders (last write wins).
     */
    public function end(): void
    {
        $name = array_pop($this->openStack);
        if ($name === null) {
            throw new \LogicException('SectionBuffer::end() called without a matching start()');
        }

        $content = ob_get_clean();
        if ($content === false) {
            $content = '';
        }

        $this->sections[$name] = $content;
    }

    // -----------------------------------------------------------------------
    // Retrieval
    // -----------------------------------------------------------------------

    /**
     * Return the captured content for a section, or $default if not defined.
     */
    public function get(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    /** True if the named section has been captured. */
    public function has(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    // -----------------------------------------------------------------------
    // Lifecycle
    // -----------------------------------------------------------------------

    /** Clear all captured sections (called at the start of a new top-level render). */
    public function reset(): void
    {
        $this->sections  = [];
        $this->openStack = [];
    }
}
