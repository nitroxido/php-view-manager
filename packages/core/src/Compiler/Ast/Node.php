<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * Base class for all AST nodes produced by the parser.
 */
abstract class Node
{
    public function __construct(
        public readonly int    $line,
        public readonly string $file,
    ) {}
}
