<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\BackupStorage;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Data\Settings\BackupSettings;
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
    public function __construct(
        private readonly Container $container,
        private readonly Settings $settings,
    ) {}

    public function isSetUp(): bool
    {
        return $this->isFixed() || $this->connectedStorage() !== null;
    }

    /**
     * Whether the server decides with `BACKUP_DISK`, and nobody can choose.
     */
    public function isFixed(): bool
    {
        return $this->configuredName() !== null;
    }

    /**
     * Whether new backups are copied: a storage is set up and the
     * administrators did not choose to keep them on this server only.
     */
    public function takesCopies(): bool
    {
        return $this->isFixed() || ($this->settings->get(BackupSettings::class)->copy_off_server && $this->connectedStorage() !== null);
    }

    /**
     * Also gives the storage when no new backups are copied to it, to get an
     * older one back. Null when nothing is set up.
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
