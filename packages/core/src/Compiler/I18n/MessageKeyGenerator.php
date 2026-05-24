<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\I18n;

/**
 * Deterministic i18n message key generator.
 *
 * Key format:  {namespace}.{crc32hex8}
 *
 * The hash is based on the canonical message text (lowercased, whitespace-
 * normalised) so identical messages in the same namespace receive the same key.
 * Explicit overrides via @key('...') bypass this generator entirely.
 */
final class MessageKeyGenerator
{
    public function generate(string $namespace, string $message): string
    {
        $canonical = mb_strtolower(preg_replace('/\s+/', ' ', trim($message)) ?? '', 'UTF-8');
        $hash      = sprintf('%08x', crc32($canonical));

        $ns = $namespace !== '' ? rtrim($namespace, '.') . '.' : '';

        return "{$ns}{$hash}";
    }
}
