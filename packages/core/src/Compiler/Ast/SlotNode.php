<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @slot('name') ... @endslot */
final class SlotNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        public readonly string $name,
        public array  $body,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
