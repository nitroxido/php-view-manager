<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime\I18n;

/**
 * No-op translator: returns the message key unchanged.
 *
 * Used when i18n is disabled or in unit tests that don't need real translations.
 */
final class NullTranslator implements TranslatorContract
{
    private string $locale;

    public function __construct(string $locale = 'en')
    {
        $this->locale = $locale;
    }

    public function trans(string $key, array $params = [], ?string $locale = null): string
    {
        return $key;
    }

    public function has(string $key, ?string $locale = null): bool
    {
        return false;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }
}
