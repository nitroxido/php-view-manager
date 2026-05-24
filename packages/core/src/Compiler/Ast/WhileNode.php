<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @while ($condition) ... @endwhile */
final class WhileNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        public readonly string $condition,
        public array  $body,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
