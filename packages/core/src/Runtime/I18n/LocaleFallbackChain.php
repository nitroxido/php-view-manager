<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime\I18n;

/**
 * Resolves a requested locale into a priority-ordered fallback chain.
 *
 * Examples:
 *   requested: 'fr-CA', default: 'en'
 *   => ['fr-CA', 'fr', 'en']
 *
 *   requested: 'en',    default: 'en'
 *   => ['en']
 */
final class LocaleFallbackChain
{
    /** @var array<string, non-empty-list<string>> Maps locale tag to custom override chain. */
    private array $overrides = [];

    public function __construct(
        private readonly string $defaultLocale = 'en',
    ) {}

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Resolve a locale to a priority-ordered list of locales to try.
     *
     * @return non-empty-list<string>
     */
    public function resolve(string $locale): array
    {
        if (isset($this->overrides[$locale])) {
            return array_values($this->overrides[$locale]);
        }

        $chain = [];
        if ($locale !== '') {
            $chain[] = $locale;
        }

        // Strip the region subtag: 'fr-CA' => 'fr'
        $base = $this->stripRegion($locale);
        if ($base !== '' && $base !== $locale) {
            $chain[] = $base;
        }

        // Append the default locale (if not already present)
        if ($this->defaultLocale !== '' && !in_array($this->defaultLocale, $chain, strict: true)) {
            $chain[] = $this->defaultLocale;
        }

        if ($chain === []) {
            $chain[] = 'en';
        }

        return array_values($chain);
    }

    /**
     * Register a custom fallback chain for a specific locale.
     *
     * @param non-empty-list<string> $chain
     */
    public function setOverride(string $locale, array $chain): void
    {
        $this->overrides[$locale] = $chain;
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function stripRegion(string $locale): string
    {
        // Handles both 'fr-CA' (BCP-47 style) and 'fr_CA' (POSIX style)
        $pos = strpbrk($locale, '-_');
        if ($pos === false) {
            return $locale;
        }

        return substr($locale, 0, strcspn($locale, '-_'));
    }
}
