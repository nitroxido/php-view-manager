<?php

declare(strict_types=1);

namespace PhpViewManager\Symfony\I18n;

use PhpViewManager\Runtime\I18n\TranslatorContract;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Wraps Symfony's TranslatorInterface into the PhpViewManager TranslatorContract.
 *
 * Isolation rule: this class lives in the adapter, never in core.
 */
final class SymfonyTranslatorBridge implements TranslatorContract
{
    private string $locale;

    public function __construct(
        private readonly TranslatorInterface $translator,
        string $defaultLocale = 'en',
    ) {
        $this->locale = $this->translator->getLocale() ?: $defaultLocale;
    }

    public function trans(string $key, array $params = [], ?string $locale = null): string
    {
        return $this->translator->trans($key, $params, null, $locale ?? $this->locale);
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $translated = $this->translator->trans($key, [], null, $locale ?? $this->locale);
        return $translated !== $key;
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
