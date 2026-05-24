<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * @if ($cond) ... @elseif ($cond2) ... @else ... @endif
 *
 * Each branch: ['condition' => string|null, 'body' => Node[]]
 * The else-branch has condition === null.
 */
final class IfNode extends Node
{
    /** @param list<array{condition: string|null, body: Node[]}> $branches */
    public function __construct(
        public array $branches,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
