<?php

declare(strict_types=1);

namespace PhpViewManager\Laravel\I18n;

use Illuminate\Contracts\Translation\Translator as LaravelTranslator;
use PhpViewManager\Runtime\I18n\TranslatorContract;

/**
 * Wraps Laravel's Translator into the PhpViewManager TranslatorContract.
 *
 * Isolation rule: this class lives in the adapter, never in core.
 */
final class LaravelTranslatorBridge implements TranslatorContract
{
    public function __construct(
        private readonly LaravelTranslator $translator,
    ) {}

    public function trans(string $key, array $params = [], ?string $locale = null): string
    {
        return $this->translator->get($key, $params, $locale);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        return $this->translator->has($key, $locale);
    }

    public function getLocale(): string
    {
        return $this->translator->getLocale();
    }

    public function setLocale(string $locale): void
    {
        $this->translator->setLocale($locale);
    }
}
