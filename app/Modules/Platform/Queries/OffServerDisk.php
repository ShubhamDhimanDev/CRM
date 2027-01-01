<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\BackupStorage;
use App\Modules\Platform\Data\BackupNotPossible;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Where copies of the backups go (TASK-0201): the disk in `BACKUP_DISK`, or
 * else the storage connected under Admin, Connections. The first also works on
 * a new server, whose database has no connections yet.
 */
class OffServerDisk
{
    public function __construct(private readonly Container $container) {}

    public function isSetUp(): bool
    {
        return $this->configuredName() !== null || $this->connectedStorage() !== null;
    }

    /**
     * Null when nothing is set up.
     *
     * @throws BackupNotPossible
     */
    public function get(): ?Filesystem
    {
        $name = $this->configuredName();

        return $name !== null ? Storage::disk($name) : $this->connectedStorage()?->disk();
    }

    /**
     * Turns what a disk threw into something that is safe to show and log.
     */
    public function failure(string $what, Throwable $exception): BackupNotPossible
    {
        if ($exception instanceof BackupNotPossible) {
            return $exception;
        }

        $storage = $this->configuredName() === null ? $this->connectedStorage() : null;

        if ($storage !== null) {
            return new BackupNotPossible("{$what} {$storage->describe($exception)}");
        }

        return new BackupNotPossible("{$what} The storage off the server failed; the log of the CRM has the details.", previous: $exception);
    }

    private function configuredName(): ?string
    {
        $name = config('backup.disk');

        return is_string($name) && $name !== '' ? $name : null;
    }

    private function connectedStorage(): ?BackupStorage
    {
        foreach ($this->container->tagged(BackupStorage::class) as $storage) {
            if ($storage instanceof BackupStorage && $storage->isConnected()) {
                return $storage;
            }
        }

        return null;
    }
}
