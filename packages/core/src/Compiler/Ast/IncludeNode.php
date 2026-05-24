<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** @include('partial.name', ['key' => $val]) */
final class IncludeNode extends Node
{
    public function __construct(
        public readonly string  $template,
        /** PHP expression for extra data array, or null. */
        public readonly ?string $dataExpr,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
