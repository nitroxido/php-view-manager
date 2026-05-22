<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime\I18n;

/**
 * Contract for ICU MessageFormat formatting.
 *
 * The default implementation uses PHP's ext-intl MessageFormatter.
 * Adapters may wrap third-party formatters.
 */
interface MessageFormatterContract
{
    /**
     * Format an ICU pattern with the given named parameters for the specified locale.
     *
     * @param array<string, mixed> $params
     */
    public function format(string $pattern, array $params, string $locale): string;
}
