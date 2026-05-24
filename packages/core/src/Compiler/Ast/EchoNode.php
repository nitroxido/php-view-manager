<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** An expression to be echoed: {{ expr }} or {!! expr !!}. */
final class EchoNode extends Node
{
    public function __construct(
        /** Raw PHP expression string. */
        public readonly string $expression,
        /** True = raw (unescaped), false = HTML-escaped. */
        public readonly bool   $raw,
        /** Optional pipe filter chain, e.g. ['upper', 'trim']. */
        public readonly array  $filters,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
