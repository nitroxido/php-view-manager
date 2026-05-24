<?php

declare(strict_types=1);

namespace PhpViewManager\Compiler;

/**
 * Simple file-based lock manager using PID + timestamp to detect stale locks.
 *
 * A lock file contains:  <pid>:<acquired_at_unix_timestamp>
 *
 * If the lock file is older than $ttl seconds and the owning PID is no longer
 * running, the lock is considered stale and may be stolen.
 */
final class LockManager
{
    /** @var array<string,string> Maps template path to its lock file path. */
    private array $held = [];

    public function __construct(
        private readonly string $lockDir,
        private readonly int    $ttl = 30,
    ) {}

    // -----------------------------------------------------------------------
    // Public API
    // -----------------------------------------------------------------------

    /**
     * Attempt to acquire an exclusive lock for $path.
     * Returns true on success, false if another fresh lock is held.
     */
    public function acquireLock(string $path): bool
    {
        $lockFile = $this->lockFilePath($path);

        $this->ensureDir();

        // Check for an existing valid lock
        if (file_exists($lockFile)) {
            [$pid, $at] = $this->readLockFile($lockFile);

            $age = time() - $at;
            if ($age < $this->ttl && $this->pidIsRunning($pid)) {
                return false; // Valid lock held by another process
            }

            // Stale lock – remove it
            @unlink($lockFile);
        }

        $content = getmypid() . ':' . time();

        // Atomic write using exclusive fopen
        $fh = @fopen($lockFile, 'x');
        if ($fh === false) {
            return false; // Race condition – another process won
        }

        fwrite($fh, $content);
        fclose($fh);

        $this->held[$path] = $lockFile;

        return true;
    }

    /** Release a previously acquired lock. */
    public function releaseLock(string $path): void
    {
        $lockFile = $this->held[$path] ?? $this->lockFilePath($path);

        if (file_exists($lockFile)) {
            @unlink($lockFile);
        }

        unset($this->held[$path]);
    }

    /** Release all locks held by this instance (e.g. in a shutdown function). */
    public function releaseAll(): void
    {
        foreach (array_keys($this->held) as $path) {
            $this->releaseLock($path);
        }
    }

    // -----------------------------------------------------------------------
    // Internal
    // -----------------------------------------------------------------------

    private function lockFilePath(string $path): string
    {
        return $this->lockDir . DIRECTORY_SEPARATOR . md5($path) . '.lock';
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->lockDir) && !mkdir($this->lockDir, 0755, recursive: true) && !is_dir($this->lockDir)) {
            throw new \RuntimeException("Cannot create lock directory: {$this->lockDir}");
        }
    }

    /** @return array{int, int} [pid, timestamp] */
    private function readLockFile(string $lockFile): array
    {
        $content = @file_get_contents($lockFile);
        if ($content === false) {
            return [0, 0];
        }

        $parts = explode(':', $content, 2);
        return [(int)($parts[0] ?? 0), (int)($parts[1] ?? 0)];
    }

    private function pidIsRunning(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        // POSIX: sending signal 0 checks process existence without killing it
        return function_exists('posix_kill') && posix_kill($pid, 0);
    }
}
