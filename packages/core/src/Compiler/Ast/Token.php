<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

readonly class Token
{
    public function __construct(
        public TokenType $type,
        /** Directive name (DIRECTIVE), expression body (ECHO/RAW_ECHO), or literal text (TEXT). */
        public string    $value,
        public int       $line,
        public int       $col,
        public string    $file,
        /** Raw argument string inside parentheses for DIRECTIVE tokens, null otherwise. */
        public ?string   $args = null,
    ) {}

    public function is(TokenType ...$types): bool
    {
        return in_array($this->type, $types, strict: true);
    }

    public function isDirective(string $name): bool
    {
        return $this->type === TokenType::DIRECTIVE
            && strcasecmp($this->value, $name) === 0;
    }

    public function location(): string
    {
        return "{$this->file}:{$this->line}:{$this->col}";
    }
}
