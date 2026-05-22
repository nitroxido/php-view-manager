<?php

declare(strict_types=1);

namespace PhpViewManager\Cache;

/**
 * In-memory cache.  Data is lost at process end.
 *
 * Primarily used in tests and during development where you want
 * the cache API available but don't want persistent side-effects.
 */
final class ArrayCache implements CacheProvider
{
    /** @var array<string, array{value: string, expiresAt: int|null, tags: string[], storedAt: int}> */
    private array $store = [];

    // -----------------------------------------------------------------------
    // CacheProvider
    // -----------------------------------------------------------------------

    public function get(string $key): ?string
    {
        if (!isset($this->store[$key])) {
            return null;
        }

        $entry = $this->store[$key];

        if ($entry['expiresAt'] !== null && $entry['expiresAt'] < time()) {
            unset($this->store[$key]);
            return null;
        }

        return $entry['value'];
    }

    public function put(string $key, string $value, ?int $ttl = null, array $tags = []): void
    {
        $this->store[$key] = [
            'value'     => $value,
            'expiresAt' => $ttl !== null ? time() + $ttl : null,
            'tags'      => $tags,
            'storedAt'  => time(),
        ];
    }

    public function forget(string $key): void
    {
        unset($this->store[$key]);
    }

    public function flush(array $tags = []): void
    {
        if (empty($tags)) {
            $this->store = [];
            return;
        }

        foreach ($this->store as $key => $entry) {
            if (!empty(array_intersect($tags, $entry['tags']))) {
                unset($this->store[$key]);
            }
        }
    }

    public function isStale(string $key, int $since): bool
    {
        if (!isset($this->store[$key])) {
            return true;
        }

        return (time() - $this->store[$key]['storedAt']) >= $since;
    }

    /** Return the total number of active entries. */
    public function count(): int
    {
        return count($this->store);
    }
}
