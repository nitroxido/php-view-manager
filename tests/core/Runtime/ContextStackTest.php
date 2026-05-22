<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\Runtime;

use PhpViewManager\Runtime\ContextStack;
use PHPUnit\Framework\TestCase;

final class ContextStackTest extends TestCase
{
    public function testPushAndGet(): void
    {
        $ctx = new ContextStack();
        $ctx->push(['name' => 'Alice']);

        $this->assertSame('Alice', $ctx->get('name'));
    }

    public function testPopRemovesFrame(): void
    {
        $ctx = new ContextStack();
        $ctx->push(['name' => 'Alice']);
        $ctx->pop();

        $this->assertNull($ctx->get('name'));
    }

    public function testChildShadowsParent(): void
    {
        $ctx = new ContextStack();
        $ctx->push(['name' => 'Alice']);
        $ctx->push(['name' => 'Bob']);

        $this->assertSame('Bob', $ctx->get('name'));
    }

    public function testDotPathAccess(): void
    {
        $ctx = new ContextStack();
        $ctx->push(['user' => ['name' => 'Alice']]);

        $this->assertSame('Alice', $ctx->get('user.name'));
    }

    public function testDefaultReturnedWhenMissing(): void
    {
        $ctx = new ContextStack();
        $this->assertSame('fallback', $ctx->get('missing', 'fallback'));
    }

    public function testAllMergesFrames(): void
    {
        $ctx = new ContextStack();
        $ctx->push(['a' => 1]);
        $ctx->push(['b' => 2]);

        $all = $ctx->all();
        $this->assertSame(1, $all['a']);
        $this->assertSame(2, $all['b']);
    }

    public function testDepth(): void
    {
        $ctx = new ContextStack();
        $this->assertSame(0, $ctx->depth());

        $ctx->push([]);
        $this->assertSame(1, $ctx->depth());

        $ctx->push([]);
        $this->assertSame(2, $ctx->depth());

        $ctx->pop();
        $this->assertSame(1, $ctx->depth());
    }
}
