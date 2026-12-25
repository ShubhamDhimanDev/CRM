<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the uploaded file and the report of imports that ended a week ago,
 * and of uploads nobody started (TASK-0065); the runs stay as a record. A
 * file that cannot be deleted is tried again the next day.
 */
#[Signature('platform:prune-imports')]
#[Description('Delete the files of CSV imports older than 7 days')]
class PruneImportsCommand extends Command
{
    public function handle(): int
    {
        $disk = Storage::disk(ImportRun::DISK);
        $before = now()->subDays(ImportRun::RETENTION_DAYS);
        $deleted = 0;
        $failed = 0;

        ImportRun::query()
            ->whereNotNull('file_path')
            ->where(fn ($query) => $query
                ->where('finished_at', '<=', $before)
                ->orWhere(fn ($waiting) => $waiting->where('status', ImportRunStatus::Mapping)->where('created_at', '<=', $before)))
            ->eachById(function (ImportRun $run) use ($disk, &$deleted, &$failed): void {
                foreach (array_filter([$run->file_path, $run->report_path]) as $path) {
                    if ($disk->exists($path) && ! $disk->delete($path)) {
                        $failed++;

                        return;
                    }
                }

                $run->update([
                    'file_path' => null,
                    'report_path' => null,
                    ...($run->status === ImportRunStatus::Mapping ? ['status' => ImportRunStatus::Cancelled, 'finished_at' => now()] : []),
                ]);
                $deleted++;
            });

        $this->components->info("Deleted the files of {$deleted} imports.");

        if ($failed > 0) {
            $this->components->error("The files of {$failed} imports could not be deleted.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
