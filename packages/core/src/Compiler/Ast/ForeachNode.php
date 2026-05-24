<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @foreach ($items as $item) ... @endforeach  */
final class ForeachNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        /** Full expression as written, e.g. "$items as $key => $item". */
        public readonly string $expression,
        public array  $body,
        /** Whether a $loop metadata variable should be injected. */
        public readonly bool   $injectLoopMeta,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
