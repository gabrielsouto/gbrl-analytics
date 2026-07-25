<?php
declare(strict_types=1);

namespace AnalyticsLite\Core;

/**
 * Advisory file lock (flock) for CLI jobs. Compatible with shared hosting:
 * no Redis, no DB advisory locks required. Guards against concurrent
 * cron runs of aggregate/cleanup.
 */
final class FileLock
{
    /** @var resource|null */
    private $handle = null;
    private string $path;

    public function __construct(string $name)
    {
        $dir = Config::get('paths.locks', ANALYTICS_ROOT . '/storage/locks');
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $this->path = $dir . '/' . preg_replace('/[^a-z0-9_.-]/i', '_', $name) . '.lock';
    }

    /** Returns true if the lock was acquired, false if another process holds it. */
    public function acquire(): bool
    {
        $this->handle = fopen($this->path, 'c');
        if ($this->handle === false) {
            return false;
        }
        if (!flock($this->handle, LOCK_EX | LOCK_NB)) {
            fclose($this->handle);
            $this->handle = null;
            return false;
        }
        ftruncate($this->handle, 0);
        fwrite($this->handle, (string) getmypid());
        fflush($this->handle);
        return true;
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }

    public function __destruct()
    {
        $this->release();
    }
}
