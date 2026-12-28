<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Queries\Backups;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copies every encrypted backup that is not there yet to the disk in
 * `backup.disk` (TASK-0200), so a copy that failed is made up for by the next
 * run. Does nothing without a disk.
 */
class CopyBackupsOffServer
{
    public function __construct(
        private readonly Backups $backups,
        private readonly PruneBackups $pruneBackups,
    ) {}

    public static function disk(): ?Filesystem
    {
        $name = config('backup.disk');

        return is_string($name) ? Storage::disk($name) : null;
    }

    /**
     * @throws BackupNotPossible
     */
    public function handle(): void
    {
        if (config('backup.disk') === null) {
            return;
        }

        if (blank(config('backup.password'))) {
            throw new BackupNotPossible('The backup is on the server only. Set BACKUP_PASSWORD: backups leave the server only encrypted.');
        }

        try {
            $this->copy(self::disk() ?? throw new BackupNotPossible('BACKUP_DISK is not a filesystem disk.'));
        } catch (BackupNotPossible $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('The backup could not be copied off the server.', ['exception' => $exception]);

            throw new BackupNotPossible('The backup is on the server only. It could not be copied to the disk in BACKUP_DISK; the log of the CRM has the details.', previous: $exception);
        }
    }

    private function copy(Filesystem $disk): void
    {
        $present = $disk->files();

        foreach ($this->backups->all() as $backup) {
            if ($backup->isEncrypted !== true) {
                continue;
            }

            // One that is there in part, from a copy that broke off, is copied again.
            if (! in_array($backup->name(), $present, true) || $disk->size($backup->name()) !== $backup->size) {
                $stream = fopen($backup->path, 'r');
                $isCopied = $stream !== false && $disk->writeStream($backup->name(), $stream);

                if (is_resource($stream)) {
                    fclose($stream);
                }

                if (! $isCopied || $disk->size($backup->name()) !== $backup->size) {
                    throw new BackupNotPossible('The backup is on the server only. The disk in BACKUP_DISK did not take the copy.');
                }
            }

            if (! $backup->isCopiedOffServer) {
                $this->backups->markCopiedOffServer($backup);
            }
        }

        $this->pruneBackups->handleDisk($disk);
    }
}
