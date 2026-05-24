<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime\I18n;

use MessageFormatter;

/**
 * ICU catalog-backed translator.
 *
 * Loads JSON catalogs from disk (lazy, per-locale) and uses PHP's built-in
 * MessageFormatter (ext-intl) to resolve ICU patterns with placeholders.
 *
 * Catalog files are expected at: {catalogPath}/{locale}.json
 */
final class IcuCatalogLoader implements TranslatorContract
{
    private string $locale;

    /** @var array<string, array<string, mixed>> Maps locale tag to message map. */
    private array $catalogs = [];

    private LocaleFallbackChain $fallbackChain;

    public function __construct(
        private readonly string $catalogPath,
        string $defaultLocale = 'en',
    ) {
        $this->locale        = $defaultLocale;
        $this->fallbackChain = new LocaleFallbackChain($defaultLocale);
    }

    // -----------------------------------------------------------------------
    // TranslatorContract
    // -----------------------------------------------------------------------

    public function trans(string $key, array $params = [], ?string $locale = null): string
    {
        $activeLocale = $locale ?? $this->locale;
        $chain        = $this->fallbackChain->resolve($activeLocale);

        foreach ($chain as $candidate) {
            $catalog = $this->loadCatalog($candidate);
            if (isset($catalog[$key])) {
                $entry   = $catalog[$key];
                $pattern = is_array($entry) ? ($entry['translation'] ?? $entry['message'] ?? $key) : (string)$entry;

                if (!empty($params)) {
                    return $this->format($pattern, $params, $candidate);
                }

                return $pattern;
            }
        }

        // Fallback: return key itself (keeps UI functional even with missing translations)
        return $key;
    }

    public function has(string $key, ?string $locale = null): bool
    {
        $chain = $this->fallbackChain->resolve($locale ?? $this->locale);

        foreach ($chain as $candidate) {
            if (isset($this->loadCatalog($candidate)[$key])) {
                return true;
            }
        }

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

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function loadCatalog(string $locale): array
    {
        if (isset($this->catalogs[$locale])) {
            return $this->catalogs[$locale];
        }

        // Reject locales that contain path-unsafe characters.
        // Valid locale tags are alphanumeric with hyphens or underscores (e.g. en, fr-CA, zh_Hans).
        if (!preg_match('/^[a-zA-Z0-9_\-]+$/', $locale) || str_contains($locale, '..')) {
            return $this->catalogs[$locale] = [];
        }

        $file = $this->catalogPath . DIRECTORY_SEPARATOR . $locale . '.json';

        if (!file_exists($file)) {
            return $this->catalogs[$locale] = [];
        }

        $raw = file_get_contents($file);
        if ($raw === false) {
            return $this->catalogs[$locale] = [];
        }

        try {
            $data = json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->catalogs[$locale] = [];
        }

        return $this->catalogs[$locale] = $data['messages'] ?? [];
    }

    private function format(string $pattern, array $params, string $locale): string
    {
        if (!class_exists(MessageFormatter::class)) {
            // ext-intl not available – do basic named-placeholder substitution
            foreach ($params as $name => $value) {
                $pattern = str_replace('{' . $name . '}', (string)$value, $pattern);
            }
            return $pattern;
        }

        $fmt    = new MessageFormatter($locale, $pattern);
        $result = $fmt->format($params);

        if ($result === false) {
            // On format error, return raw pattern (graceful degradation)
            return $pattern;
        }

        return $result;
    }
}
