<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @extends('layouts.app') */
final class LayoutNode extends Node
{
    public function __construct(
        public readonly string $name,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
