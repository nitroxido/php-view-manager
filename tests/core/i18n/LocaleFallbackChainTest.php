<?php

declare(strict_types=1);

namespace PhpViewManager\Tests\Core\I18n;

use PhpViewManager\Runtime\I18n\LocaleFallbackChain;
use PHPUnit\Framework\TestCase;

final class LocaleFallbackChainTest extends TestCase
{
    public function testExactLocale(): void
    {
        $chain = new LocaleFallbackChain('en');
        $this->assertSame(['en'], $chain->resolve('en'));
    }

    public function testRegionStripped(): void
    {
        $chain = new LocaleFallbackChain('en');
        $result = $chain->resolve('fr-CA');
        $this->assertContains('fr-CA', $result);
        $this->assertContains('fr', $result);
    }

    public function testDefaultLocaleAppended(): void
    {
        $chain  = new LocaleFallbackChain('en');
        $result = $chain->resolve('fr');
        $this->assertSame('en', end($result));
    }

    public function testSameLocaleNotDuplicated(): void
    {
        $chain  = new LocaleFallbackChain('fr');
        $result = $chain->resolve('fr');
        $this->assertCount(1, array_unique($result));
    }

    public function testOverrideChain(): void
    {
        $chain = new LocaleFallbackChain('en');
        $chain->setOverride('pt-BR', ['pt-BR', 'pt', 'es', 'en']);

        $this->assertSame(['pt-BR', 'pt', 'es', 'en'], $chain->resolve('pt-BR'));
    }
}
