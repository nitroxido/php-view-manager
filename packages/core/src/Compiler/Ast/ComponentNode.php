<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @component('name', ['prop' => $val]) ... @endcomponent */
final class ComponentNode extends Node
{
    /** @param SlotNode[] $slots */
    public function __construct(
        public readonly string  $name,
        /** PHP expression for props array, or null. */
        public readonly ?string $propsExpr,
        public array   $slots,
        /** Body nodes that form the implicit default slot. */
        public array   $defaultSlot,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
