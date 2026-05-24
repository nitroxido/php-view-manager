<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

enum TokenType
{
    /** Raw text between template expressions */
    case TEXT;
    /** Escaped echo: {{ expr }} */
    case ECHO;
    /** Unescaped echo: {!! expr !!} */
    case RAW_ECHO;
    /** Template directive: @name or @name(args) */
    case DIRECTIVE;
    /** End of token stream */
    case EOF;
}
