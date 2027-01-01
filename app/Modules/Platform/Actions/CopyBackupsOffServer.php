<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Data\BackupNotPossible;
use App\Modules\Platform\Queries\Backups;
use App\Modules\Platform\Queries\OffServerDisk;
use Illuminate\Contracts\Filesystem\Filesystem;
use Throwable;

/**
 * Copies every encrypted backup that is not there yet to the storage off
 * the server (TASK-0200, TASK-0201), so a copy that failed is made up for by
 * the next run. Does nothing when none is
 * set up, or when the administrators keep the backups on this server only.
 */
class CopyBackupsOffServer
{
    public function __construct(
        private readonly Backups $backups,
        private readonly PruneBackups $pruneBackups,
        private readonly OffServerDisk $offServerDisk,
    ) {}

    /**
     * @throws BackupNotPossible
     */
    public function handle(): void
    {
        if (! $this->offServerDisk->takesCopies()) {
            return;
        }

        if (! $this->backups->hasPassword()) {
            throw new BackupNotPossible('The backup is on the server only. Set BACKUP_PASSWORD: backups leave the server only encrypted.');
        }

        try {
            $disk = $this->offServerDisk->get();

            if ($disk !== null) {
                $this->copy($disk);
            }
        } catch (Throwable $exception) {
            throw $this->offServerDisk->failure('The backup is on the server only.', $exception);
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
                    throw new BackupNotPossible('The backup is on the server only. The storage off the server did not take the copy whole.');
                }
            }

            if (! $backup->isCopiedOffServer) {
                $this->backups->markCopiedOffServer($backup);
            }
        }

        $this->pruneBackups->handleDisk($disk);
    }
}
