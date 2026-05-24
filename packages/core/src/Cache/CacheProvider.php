<?php

declare(strict_types=1);

namespace PhpViewManager\Cache;

/**
 * Fragment cache contract.
 *
 * All keys may include a locale segment to prevent cross-locale bleed.
 * Recommended key format: "view:{templateName}:{sectionName}:{locale}:{dataHash}"
 */
interface CacheProvider
{
    /** Retrieve a cached value, or null if missing / expired. */
    public function get(string $key): ?string;

    /**
     * Store a value.
     *
     * @param int|null     $ttl   Seconds until expiry; null = no expiry.
     * @param string[]     $tags  Tag names for grouped invalidation.
     */
    public function put(string $key, string $value, ?int $ttl = null, array $tags = []): void;

    /** Remove a single cache entry. */
    public function forget(string $key): void;

    /**
     * Flush all entries that carry ALL of the specified tags.
     * If $tags is empty, flush everything.
     *
     * @param string[] $tags
     */
    public function flush(array $tags = []): void;

    /**
     * True if the key exists AND its stored-at timestamp is older than $since seconds ago.
     * Useful for time-based partial invalidation.
     */
    public function isStale(string $key, int $since): bool;
}
