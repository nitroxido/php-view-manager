<?php

declare(strict_types=1);

namespace PhpViewManager\Runtime;

/**
 * Pluggable HTML/attribute/JS/URL/CSS output escaper.
 *
 * Default context: 'html' (htmlspecialchars ENT_QUOTES | ENT_SUBSTITUTE, UTF-8).
 *
 * Additional contexts (attr, js, url, css, raw) are built-in.
 * Custom contexts can be registered at runtime via register().
 */
final class Escaper
{
    /** @var array<string, callable(mixed): string> */
    private array $strategies;

    public function __construct()
    {
        $this->strategies = [
            'html' => static fn(mixed $v): string =>
                htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),

            'attr' => static fn(mixed $v): string =>
                htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),

            'js' => static fn(mixed $v): string =>
                json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR),

            'url' => static fn(mixed $v): string =>
                rawurlencode((string)$v),

            'css' => static function (mixed $v): string {
                $str    = (string)$v;
                $result = '';
                for ($i = 0, $len = strlen($str); $i < $len; $i++) {
                    $c = $str[$i];
                    if (ctype_alnum($c) || $c === '-' || $c === '_') {
                        $result .= $c;
                    } else {
                        $result .= '\\' . bin2hex($c);
                    }
                }
                return $result;
            },

            'raw' => static fn(mixed $v): string => (string)$v,
        ];
    }

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Escape $value using the named context strategy.
     *
     * @throws \InvalidArgumentException for unknown context
     */
    public function escape(mixed $value, string $context = 'html'): string
    {
        if (!isset($this->strategies[$context])) {
            throw new \InvalidArgumentException("Unknown escape context: '{$context}'");
        }

        return ($this->strategies[$context])($value);
    }

    /** Alias: return $value as-is (unescaped). */
    public function raw(mixed $value): string
    {
        return (string)$value;
    }

    /**
     * Register (or override) a custom escape context.
     *
     * @param callable(mixed): string $fn
     */
    public function register(string $context, callable $fn): void
    {
        $this->strategies[$context] = $fn;
    }

    /** True if $context is registered. */
    public function has(string $context): bool
    {
        return isset($this->strategies[$context]);
    }
}
