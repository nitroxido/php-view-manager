<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\Runtime;

use PhpViewManager\Runtime\Escaper;
use PHPUnit\Framework\TestCase;

final class EscaperTest extends TestCase
{
    private Escaper $escaper;

    protected function setUp(): void
    {
        $this->escaper = new Escaper();
    }

    public function testHtmlEscape(): void
    {
        $this->assertSame('&lt;b&gt;bold&lt;/b&gt;', $this->escaper->escape('<b>bold</b>'));
    }

    public function testHtmlEscapesQuotes(): void
    {
        $this->assertSame('&quot;hello&quot;', $this->escaper->escape('"hello"'));
    }

    public function testRawReturnsUnchanged(): void
    {
        $html = '<b>bold</b>';
        $this->assertSame($html, $this->escaper->raw($html));
    }

    public function testUrlContext(): void
    {
        $encoded = $this->escaper->escape('hello world', 'url');
        $this->assertSame('hello%20world', $encoded);
    }

    public function testJsContext(): void
    {
        $encoded = $this->escaper->escape('<script>', 'js');
        $this->assertStringNotContainsString('<', $encoded);
    }

    public function testCustomContext(): void
    {
        $this->escaper->register('upper', fn($v) => strtoupper((string)$v));
        $this->assertSame('HELLO', $this->escaper->escape('hello', 'upper'));
    }

    public function testUnknownContextThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->escaper->escape('x', 'unknown_context_xyz');
    }
}
