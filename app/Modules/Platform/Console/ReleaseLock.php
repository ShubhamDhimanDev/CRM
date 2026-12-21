<?php

namespace App\Modules\Platform\Console;

use RuntimeException;

/**
 * The process lock that lets one `crm:install` or `crm:upgrade` run at a
 * time on the server (REV-0015 finding 1).
 *
 * It is an exclusive `flock` on a file under `storage/`, not a cache lock:
 * a first install has no `cache_locks` table yet, and the operating system
 * frees a file lock when the process dies, so a killed run never blocks the
 * next one. The file itself is never deleted; only the lock on it matters.
 */
class ReleaseLock
{
    /**
     * @var resource|null
     */
    private $handle = null;

    private readonly string $path;

    /**
     * @param  string|null  $path  The lock file; null for the install's own
     */
    public function __construct(?string $path = null)
    {
        $this->path = $path ?? storage_path('framework/cache/crm-release.lock');
    }

    /**
     * Takes the lock without waiting; false when another process holds it.
     *
     * @throws RuntimeException when the lock file cannot be opened
     */
    public function acquire(): bool
    {
        $handle = @fopen($this->path, 'c');

        if ($handle === false) {
            throw new RuntimeException("The lock file [{$this->path}] cannot be opened; check that the user running this command may write to it.");
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }

        $this->handle = $handle;

        return true;
    }

    public function release(): void
    {
        if ($this->handle === null) {
            return;
        }

        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
