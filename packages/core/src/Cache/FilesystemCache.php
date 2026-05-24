<?php

declare(strict_types=1);

namespace PhpViewManager\Cache;

/**
 * Filesystem-backed fragment cache.
 *
 * Layout on disk:
 *   {cacheDir}/
 *     {md5(key)}.cache        – serialised payload (JSON)
 *     _tags/
 *       {tag}/
 *         {md5(key)}          – empty file (membership index)
 *
 * Payload format:
 * {
 *   "key":      "original key",
 *   "value":    "...html...",
 *   "storedAt": 1234567890,
 *   "expiresAt": null | int,
 *   "tags":     ["tag1", "tag2"]
 * }
 */
final class FilesystemCache implements CacheProvider
{
    public function __construct(
        private readonly string $cacheDir,
    ) {}

    // -----------------------------------------------------------------------
    // CacheProvider
    // -----------------------------------------------------------------------

    public function get(string $key): ?string
    {
        $file = $this->payloadPath($key);

        if (!file_exists($file)) {
            return null;
        }

        $entry = $this->readEntry($file);
        if ($entry === null) {
            return null;
        }

        if ($entry['expiresAt'] !== null && $entry['expiresAt'] < time()) {
            @unlink($file);
            return null;
        }

        return $entry['value'];
    }

    public function put(string $key, string $value, ?int $ttl = null, array $tags = []): void
    {
        $this->ensureDir($this->cacheDir);

        $entry = [
            'key'       => $key,
            'value'     => $value,
            'storedAt'  => time(),
            'expiresAt' => $ttl !== null ? time() + $ttl : null,
            'tags'      => $tags,
        ];

        $json = json_encode($entry, JSON_THROW_ON_ERROR);
        file_put_contents($this->payloadPath($key), $json, LOCK_EX);

        // Update tag index
        $hash = md5($key);
        foreach ($tags as $tag) {
            $tagDir = $this->tagDir($tag);
            $this->ensureDir($tagDir);
            touch($tagDir . DIRECTORY_SEPARATOR . $hash);
        }
    }

    public function forget(string $key): void
    {
        $file = $this->payloadPath($key);
        if (!file_exists($file)) {
            return;
        }

        $entry = $this->readEntry($file);
        @unlink($file);

        if ($entry !== null) {
            $hash = md5($key);
            foreach ($entry['tags'] as $tag) {
                @unlink($this->tagDir($tag) . DIRECTORY_SEPARATOR . $hash);
            }
        }
    }

    public function flush(array $tags = []): void
    {
        if (empty($tags)) {
            $this->deleteDirectoryContents($this->cacheDir);
            return;
        }

        $keysToDelete = [];

        foreach ($tags as $tag) {
            $tagDir = $this->tagDir($tag);
            if (!is_dir($tagDir)) {
                continue;
            }

            foreach (scandir($tagDir) ?: [] as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $keysToDelete[$file] = true;
            }
        }

        foreach (array_keys($keysToDelete) as $hash) {
            $payloadFile = $this->cacheDir . DIRECTORY_SEPARATOR . $hash . '.cache';
            if (file_exists($payloadFile)) {
                @unlink($payloadFile);
            }
        }

        // Clean up tag index files
        foreach ($tags as $tag) {
            $tagDir = $this->tagDir($tag);
            if (is_dir($tagDir)) {
                $this->deleteDirectoryContents($tagDir);
            }
        }
    }

    public function isStale(string $key, int $since): bool
    {
        $file = $this->payloadPath($key);
        if (!file_exists($file)) {
            return true;
        }

        $entry = $this->readEntry($file);
        if ($entry === null) {
            return true;
        }

        return (time() - $entry['storedAt']) >= $since;
    }

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    private function payloadPath(string $key): string
    {
        return $this->cacheDir . DIRECTORY_SEPARATOR . md5($key) . '.cache';
    }

    private function tagDir(string $tag): string
    {
        return $this->cacheDir . DIRECTORY_SEPARATOR . '_tags' . DIRECTORY_SEPARATOR . md5($tag);
    }

    private function readEntry(string $file): ?array
    {
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return null;
        }

        try {
            return json_decode($raw, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0755, recursive: true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create cache directory: {$dir}");
        }
    }

    private function deleteDirectoryContents(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            is_dir($path)
                ? $this->deleteDirectoryContents($path)
                : @unlink($path);
        }
    }
}
