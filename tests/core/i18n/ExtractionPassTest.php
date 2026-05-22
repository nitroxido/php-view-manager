<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\I18n;

use PhpViewManager\Compiler\I18n\I18nExtractionPass;
use PhpViewManager\Compiler\I18n\MessageKeyGenerator;
use PhpViewManager\Compiler\Lexer;
use PhpViewManager\Compiler\Parser;
use PhpViewManager\Compiler\Ast\TransNode;
use PhpViewManager\Compiler\Ast\TextNode;
use PHPUnit\Framework\TestCase;

final class ExtractionPassTest extends TestCase
{
    private Lexer               $lexer;
    private Parser              $parser;
    private I18nExtractionPass  $pass;

    protected function setUp(): void
    {
        $this->lexer  = new Lexer();
        $this->parser = new Parser();
        $this->pass   = new I18nExtractionPass(new MessageKeyGenerator());
    }

    private function runPass(string $source): \PhpViewManager\Compiler\Ast\TemplateNode
    {
        $tokens = $this->lexer->tokenize($source);
        $ast    = $this->parser->parse($tokens);
        $this->pass->run($ast, 'test.view.php', 'test');
        return $ast;
    }

    // -----------------------------------------------------------------------
    // Constant text extraction
    // -----------------------------------------------------------------------

    public function testConstantTextIsExtracted(): void
    {
        $ast  = $this->runPass('<p>Hello World</p>');
        $body = $ast->body;

        // Should contain TransNode(s) and TextNodes for non-translatable markup
        $transNodes = array_filter($body, fn($n) => $n instanceof TransNode);
        $this->assertNotEmpty($transNodes);
    }

    public function testBlankTextNotExtracted(): void
    {
        $ast  = $this->runPass('   ');
        $body = $ast->body;

        $transNodes = array_filter($body, fn($n) => $n instanceof TransNode);
        $this->assertEmpty($transNodes);
    }

    public function testVeryShortTextNotExtracted(): void
    {
        // "Hi" is only 2 chars – below MIN_WORD_LEN
        $ast        = $this->runPass('Hi');
        $transNodes = array_filter($ast->body, fn($n) => $n instanceof TransNode);
        $this->assertEmpty($transNodes);
    }

    // -----------------------------------------------------------------------
    // Parametric text (Text + Echo sequence)
    // -----------------------------------------------------------------------

    public function testMixedTextEchoExtractedAsParametric(): void
    {
        $ast  = $this->runPass('Hello {{ $name }}!');
        $body = $ast->body;

        $transNodes = array_filter($body, fn($n) => $n instanceof TransNode);
        $this->assertCount(1, $transNodes);

        /** @var TransNode $trans */
        $trans = array_values($transNodes)[0];
        $this->assertStringContainsString('name', $trans->paramsExpr);
    }

    // -----------------------------------------------------------------------
    // @skip block
    // -----------------------------------------------------------------------

    public function testSkipBlockNotExtracted(): void
    {
        $ast  = $this->runPass('@skip' . "\n" . 'Hello World' . "\n" . '@endskip');
        $body = $ast->body;

        $transNodes = array_filter($body, fn($n) => $n instanceof TransNode);
        $this->assertEmpty($transNodes);
    }

    // -----------------------------------------------------------------------
    // MessageDescriptors returned
    // -----------------------------------------------------------------------

    public function testDescriptorsReturned(): void
    {
        $tokens = $this->lexer->tokenize('Hello World');
        $ast    = $this->parser->parse($tokens);
        $descs  = $this->pass->run($ast, 'test.view.php', 'test');

        $this->assertNotEmpty($descs);
        $this->assertSame('Hello World', $descs[0]->message);
    }
}
