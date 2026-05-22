<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * A translated text node produced by the i18n extraction pass.
 * Replaces one or more consecutive TextNode/EchoNode siblings.
 */
final class TransNode extends Node
{
    public function __construct(
        /** Message key in the catalog (e.g. 'pages.home.a1b2c3d4'). */
        public readonly string $key,
        /** PHP array expression for ICU placeholders, e.g. "['name' => $name]". */
        public readonly string $paramsExpr,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
