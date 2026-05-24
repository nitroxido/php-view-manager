<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/** Root node of a compiled template. */
final class TemplateNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        public readonly ?LayoutNode $layout,
        public array                $body,
        public readonly ?PropsNode  $props,
        public readonly ?I18nMetaNode $i18nMeta,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
