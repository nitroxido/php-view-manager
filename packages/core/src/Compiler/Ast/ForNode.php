<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @for ($i = 0; $i < $n; $i++) ... @endfor */
final class ForNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        public readonly string $init,
        public readonly string $condition,
        public readonly string $increment,
        public array  $body,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
