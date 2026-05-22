<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * A block whose text content should be skipped by the i18n extraction pass.
 * Produced by @skip ... @endskip.
 */
final class I18nSkipNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        public array $body,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
