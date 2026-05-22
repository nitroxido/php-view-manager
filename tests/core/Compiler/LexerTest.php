<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\Compiler;

use PhpViewManager\Compiler\Ast\TokenType;
use PhpViewManager\Compiler\Lexer;
use PhpViewManager\Compiler\LexerException;
use PHPUnit\Framework\TestCase;

final class LexerTest extends TestCase
{
    private Lexer $lexer;

    protected function setUp(): void
    {
        $this->lexer = new Lexer();
    }

    // -----------------------------------------------------------------------
    // TEXT
    // -----------------------------------------------------------------------

    public function testPlainTextTokenised(): void
    {
        $tokens = $this->lexer->tokenize('<p>Hello World</p>');
        $this->assertCount(2, $tokens); // TEXT + EOF
        $this->assertSame(TokenType::TEXT, $tokens[0]->type);
        $this->assertSame('<p>Hello World</p>', $tokens[0]->value);
    }

    // -----------------------------------------------------------------------
    // ECHO {{ }}
    // -----------------------------------------------------------------------

    public function testEscapedEcho(): void
    {
        $tokens = $this->lexer->tokenize('{{ $name }}');
        $this->assertSame(TokenType::ECHO, $tokens[0]->type);
        $this->assertSame('$name', $tokens[0]->value);
        $this->assertNull($tokens[0]->args);
    }

    public function testEchoWithFilter(): void
    {
        $tokens = $this->lexer->tokenize('{{ $title | upper | trim }}');
        $this->assertSame(TokenType::ECHO, $tokens[0]->type);
        $this->assertSame('$title', $tokens[0]->value);
        $this->assertSame('upper|trim', $tokens[0]->args);
    }

    // -----------------------------------------------------------------------
    // RAW_ECHO {!! !!}
    // -----------------------------------------------------------------------

    public function testRawEcho(): void
    {
        $tokens = $this->lexer->tokenize('{!! $html !!}');
        $this->assertSame(TokenType::RAW_ECHO, $tokens[0]->type);
        $this->assertSame('$html', $tokens[0]->value);
    }

    // -----------------------------------------------------------------------
    // COMMENT {{-- --}}
    // -----------------------------------------------------------------------

    public function testCommentIsDiscarded(): void
    {
        $tokens = $this->lexer->tokenize('{{-- This is a comment --}}text');
        // Comment is discarded; only TEXT + EOF
        $this->assertSame(TokenType::TEXT, $tokens[0]->type);
        $this->assertSame('text', $tokens[0]->value);
    }

    // -----------------------------------------------------------------------
    // DIRECTIVE @name(args)
    // -----------------------------------------------------------------------

    public function testDirectiveNoArgs(): void
    {
        $tokens = $this->lexer->tokenize('@else');
        $this->assertSame(TokenType::DIRECTIVE, $tokens[0]->type);
        $this->assertSame('else', $tokens[0]->value);
        $this->assertNull($tokens[0]->args);
    }

    public function testDirectiveWithArgs(): void
    {
        $tokens = $this->lexer->tokenize("@extends('layouts.app')");
        $this->assertSame(TokenType::DIRECTIVE, $tokens[0]->type);
        $this->assertSame('extends', $tokens[0]->value);
        $this->assertSame("'layouts.app'", $tokens[0]->args);
    }

    public function testDirectiveWithNestedParens(): void
    {
        $tokens = $this->lexer->tokenize('@if (count($items) > 0)');
        $this->assertSame(TokenType::DIRECTIVE, $tokens[0]->type);
        $this->assertSame('if', $tokens[0]->value);
        $this->assertSame('count($items) > 0', $tokens[0]->args);
    }

    // -----------------------------------------------------------------------
    // Error cases
    // -----------------------------------------------------------------------

    public function testUnclosedEchoThrows(): void
    {
        $this->expectException(LexerException::class);
        $this->lexer->tokenize('{{ $name ');
    }

    public function testUnclosedRawEchoThrows(): void
    {
        $this->expectException(LexerException::class);
        $this->lexer->tokenize('{!! $name ');
    }

    public function testUnclosedCommentThrows(): void
    {
        $this->expectException(LexerException::class);
        $this->lexer->tokenize('{{-- unclosed comment');
    }

    // -----------------------------------------------------------------------
    // Line tracking
    // -----------------------------------------------------------------------

    public function testLineNumberTracking(): void
    {
        $tokens = $this->lexer->tokenize("line1\nline2\n{{ \$x }}");
        $echo   = array_values(array_filter($tokens, fn($t) => $t->type === TokenType::ECHO))[0];
        $this->assertSame(3, $echo->line);
    }

    // -----------------------------------------------------------------------
    // Mixed content
    // -----------------------------------------------------------------------

    public function testMixedContent(): void
    {
        $source = '<h1>{{ $title }}</h1>';
        $tokens = $this->lexer->tokenize($source);

        $types = array_map(fn($t) => $t->type, $tokens);
        $this->assertContains(TokenType::TEXT, $types);
        $this->assertContains(TokenType::ECHO, $types);
    }
}
