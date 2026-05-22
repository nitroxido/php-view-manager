<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @try ... @catch ($e) ... @endtry – error boundary. */
final class TryNode extends Node
{
    /** @param Node[] $tryBody @param Node[] $catchBody */
    public function __construct(
        public array   $tryBody,
        /** PHP variable name for the caught exception, e.g. '$e'. */
        public readonly string  $catchVar,
        public array   $catchBody,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
