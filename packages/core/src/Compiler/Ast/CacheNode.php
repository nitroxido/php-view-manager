<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler\Ast;

/**
 * @cache('key', ttl: 3600, tags: ['foo']) ... @endcache
 *
 * The key and tags may themselves be PHP expressions evaluated at runtime.
 */
final class CacheNode extends Node
{
    /** @param Node[] $body */
    public function __construct(
        /** PHP expression that evaluates to the cache key string. */
        public readonly string  $keyExpr,
        /** PHP expression for TTL in seconds, or null for no expiry. */
        public readonly ?string $ttlExpr,
        /** PHP expression for tags array, or null. */
        public readonly ?string $tagsExpr,
        public array   $body,
        int    $line,
        string $file,
    ) {
        parent::__construct($line, $file);
    }
}
