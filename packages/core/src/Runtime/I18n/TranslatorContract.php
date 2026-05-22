<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime\I18n;

/**
 * Contract that all translator implementations must satisfy.
 *
 * Keys use the format produced by MessageKeyGenerator: {namespace}.{hash8}
 * Messages may contain ICU MessageFormat placeholders: {name}, {count, plural, ...}.
 */
interface TranslatorContract
{
    /**
     * Translate a message key, substituting $params into any ICU placeholders.
     *
     * @param array<string, mixed> $params
     */
    public function trans(string $key, array $params = [], ?string $locale = null): string;

    /** True if the key exists in the catalog for the given locale. */
    public function has(string $key, ?string $locale = null): bool;

    /** Return the currently active locale (e.g. 'en', 'fr-CA'). */
    public function getLocale(): string;

    /** Change the active locale for subsequent translations. */
    public function setLocale(string $locale): void;
}
