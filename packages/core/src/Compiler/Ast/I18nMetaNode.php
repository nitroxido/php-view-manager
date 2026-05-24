<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * Carries i18n metadata set by @namespace / @context directives.
 * There is at most one per template and it is stored on TemplateNode.
 */
final class I18nMetaNode extends Node
{
    public function __construct(
        public readonly string  $namespace,
        public readonly ?string $context,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
