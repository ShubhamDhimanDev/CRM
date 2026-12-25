<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Models\ExportRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the files of expired exports (DES-0007, DES-0008 "Scheduler");
 * the runs stay as a record. A file that cannot be deleted is tried again
 * the next day.
 */
#[Signature('platform:prune-exports')]
#[Description('Delete CSV export files older than 7 days')]
class PruneExportsCommand extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk(ExportRun::DISK);
        $deleted = 0;
        $failed = 0;

        ExportRun::query()
            ->whereNotNull('file_path')
            ->where('expires_at', '<=', now())
            ->eachById(function (ExportRun $run) use ($disk, &$deleted, &$failed): void {
                $path = (string) $run->file_path;

                if ($disk->exists($path) && ! $disk->delete($path)) {
                    $failed++;

                    return;
                }

                $run->update(['file_path' => null]);
                $deleted++;
            });

        $this->components->info("Deleted {$deleted} export files.");

        if ($failed > 0) {
            $this->components->error("{$failed} export files could not be deleted.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
