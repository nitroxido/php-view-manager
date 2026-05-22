<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * @props(['name' => 'string', 'size' => 'int', 'active' => 'bool'])
 *
 * Typed prop declarations for components.
 * The raw PHP array literal is preserved for the code generator.
 */
final class PropsNode extends Node
{
    public function __construct(
        /** Raw PHP array expression, e.g. "['name' => 'string', 'size' => 'int=0']". */
        public readonly string $rawExpr,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
