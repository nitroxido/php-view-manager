<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\Compiler;

use PhpViewManager\Compiler\Ast\EchoNode;
use PhpViewManager\Compiler\Ast\ForeachNode;
use PhpViewManager\Compiler\Ast\IfNode;
use PhpViewManager\Compiler\Ast\IncludeNode;
use PhpViewManager\Compiler\Ast\LayoutNode;
use PhpViewManager\Compiler\Ast\SectionNode;
use PhpViewManager\Compiler\Ast\TextNode;
use PhpViewManager\Compiler\Ast\YieldNode;
use PhpViewManager\Compiler\Lexer;
use PhpViewManager\Compiler\ParseException;
use PhpViewManager\Compiler\Parser;
use PHPUnit\Framework\TestCase;

final class ParserTest extends TestCase
{
    private Lexer  $lexer;
    private Parser $parser;

    protected function setUp(): void
    {
        $this->lexer  = new Lexer();
        $this->parser = new Parser();
    }

    private function parse(string $source): \PhpViewManager\Compiler\Ast\TemplateNode
    {
        $tokens = $this->lexer->tokenize($source);
        return $this->parser->parse($tokens);
    }

    // -----------------------------------------------------------------------
    // Layout / extends
    // -----------------------------------------------------------------------

    public function testExtendsProducesLayoutNode(): void
    {
        $ast = $this->parse("@extends('layouts.app')\n");
        $this->assertInstanceOf(LayoutNode::class, $ast->layout);
        $this->assertSame('layouts.app', $ast->layout->name);
    }

    // -----------------------------------------------------------------------
    // Sections
    // -----------------------------------------------------------------------

    public function testSectionProducesSectionNode(): void
    {
        $ast = $this->parse("@section('content')\n<p>Hello</p>\n@endsection");
        $this->assertCount(1, $ast->body);
        $section = $ast->body[0];
        $this->assertInstanceOf(SectionNode::class, $section);
        $this->assertSame('content', $section->name);
    }

    public function testYieldProducesYieldNode(): void
    {
        $ast  = $this->parse("@yield('content', 'default text')");
        $node = $ast->body[0];
        $this->assertInstanceOf(YieldNode::class, $node);
        $this->assertSame('content', $node->name);
        $this->assertSame('default text', $node->default);
    }

    // -----------------------------------------------------------------------
    // Echo
    // -----------------------------------------------------------------------

    public function testEchoProducesEchoNode(): void
    {
        $ast  = $this->parse('{{ $name }}');
        $node = $ast->body[0];
        $this->assertInstanceOf(EchoNode::class, $node);
        $this->assertSame('$name', $node->expression);
        $this->assertFalse($node->raw);
    }

    public function testRawEchoProducesEchoNodeRaw(): void
    {
        $ast  = $this->parse('{!! $html !!}');
        $node = $ast->body[0];
        $this->assertInstanceOf(EchoNode::class, $node);
        $this->assertTrue($node->raw);
    }

    // -----------------------------------------------------------------------
    // If
    // -----------------------------------------------------------------------

    public function testIfElseEndif(): void
    {
        $ast  = $this->parse("@if (\$x > 0)\n<p>pos</p>\n@else\n<p>neg</p>\n@endif");
        $node = $ast->body[0];
        $this->assertInstanceOf(IfNode::class, $node);
        $this->assertCount(2, $node->branches);
        $this->assertSame('$x > 0', $node->branches[0]['condition']);
        $this->assertNull($node->branches[1]['condition']); // else branch
    }

    // -----------------------------------------------------------------------
    // Foreach
    // -----------------------------------------------------------------------

    public function testForeachProducesNode(): void
    {
        $ast  = $this->parse("@foreach (\$items as \$item)\n{{ \$item }}\n@endforeach");
        $node = $ast->body[0];
        $this->assertInstanceOf(ForeachNode::class, $node);
        $this->assertSame('$items as $item', $node->expression);
    }

    // -----------------------------------------------------------------------
    // Include
    // -----------------------------------------------------------------------

    public function testIncludeProducesNode(): void
    {
        $ast  = $this->parse("@include('partials.nav')");
        $node = $ast->body[0];
        $this->assertInstanceOf(IncludeNode::class, $node);
        $this->assertSame('partials.nav', $node->template);
    }

    public function testIncludeWithDotDotThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->parse("@include('../secret')");
    }

    // -----------------------------------------------------------------------
    // Error: unclosed section
    // -----------------------------------------------------------------------

    public function testUnclosedSectionThrows(): void
    {
        $this->expectException(ParseException::class);
        $this->parse("@section('title')\n<h1>Open</h1>");
    }
}
