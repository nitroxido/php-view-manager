<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** Plain text/HTML content that appears verbatim in the output. */
final class TextNode extends Node
{
    public function __construct(
        public readonly string $content,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }

    public function isBlankish(): bool
    {
        return trim($this->content) === '';
    }
}
