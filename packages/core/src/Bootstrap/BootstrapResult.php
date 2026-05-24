<?php

declare(strict_types=1);

namespace PhpViewManager\Bootstrap;

/** Value object returned by BootstrapCompiler::bootstrap(). */
final readonly class BootstrapResult
{
    /**
     * @param int      $compiled  Number of templates compiled in this run.
     * @param int      $skipped   Number of templates skipped (up-to-date).
     * @param string[] $errors    Compile error messages keyed by template name.
     * @param float    $duration  Wall-clock time in seconds.
     */
    public function __construct(
        public int   $compiled,
        public int   $skipped,
        public array $errors,
        public bool  $success,
        public float $duration,
    ) {}

    public static function empty(): self
    {
        return new self(0, 0, [], true, 0.0);
    }
}
