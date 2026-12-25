<?php

namespace App\Modules\Platform\Jobs;

use App\Modules\Platform\Actions\RecordListExport;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Enums\ExportRunStatus;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\ExportFinished;
use App\Modules\Platform\Models\ExportRun;
use App\Modules\Platform\Queries\ListExport;
use App\Modules\Platform\Queries\ListQuery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Writes the CSV file of a queued export (DES-0007 "Exporters"), with what
 * the requester may see and export now. The export fails when they may no
 * longer export the list, or when a filter or column is gone: without it the
 * file would have other rows than asked for.
 */
class RunListExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 30;

    public function __construct(public int $exportRunId)
    {
        $this->onQueue(QueueName::Reports->value);
        $this->afterCommit();
    }

    public function handle(ListRegistry $lists, ListQuery $listQuery, ListExport $listExport, RecordListExport $recordListExport): void
    {
        $run = ExportRun::query()->with('requester')->find($this->exportRunId);

        if ($run === null || ! in_array($run->status, [ExportRunStatus::Queued, ExportRunStatus::Running], true)) {
            return;
        }

        $user = $run->requester;

        if ($user->deactivated_at !== null || ! $listExport->isAllowed($user, $run->exporter)) {
            $this->markFailed($run);

            return;
        }

        $schema = $lists->schemaFor($run->exporter, $user);

        try {
            $state = $listQuery->resolve($schema, [
                'filters' => $run->filters,
                'sort' => $run->sort === null ? null : ($run->sort['direction'] === 'desc' ? '-' : '').$run->sort['column'],
                'columns' => $run->columns,
                'search' => $run->search,
            ])->state;
        } catch (ValidationException) {
            $this->markFailed($run);

            return;
        }

        $run->update(['status' => ExportRunStatus::Running]);

        $stream = tmpfile();

        if ($stream === false) {
            throw new RuntimeException('The export file cannot be written.');
        }

        $rows = $listExport->write($stream, $schema, $state, $user);
        rewind($stream);

        $path = 'exports/'.Str::uuid()->toString().'.csv';

        if (! Storage::disk(ExportRun::DISK)->writeStream($path, $stream)) {
            throw new RuntimeException('The export file cannot be stored.');
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        DB::transaction(function () use ($run, $rows, $path, $recordListExport, $user, $state): void {
            $run->update([
                'status' => ExportRunStatus::Completed,
                'row_count' => $rows,
                'file_path' => $path,
                'finished_at' => now(),
                'expires_at' => now()->addDays(ExportRun::RETENTION_DAYS),
            ]);
            $recordListExport->handle($user, $run->exporter, $state, $rows, $run);

            DB::afterCommit(fn () => ExportFinished::dispatch($run->id));
        });
    }

    /**
     * The last try failed, or the worker gave up on the job.
     */
    public function failed(?Throwable $exception): void
    {
        $run = ExportRun::query()->find($this->exportRunId);

        if ($run !== null && in_array($run->status, [ExportRunStatus::Queued, ExportRunStatus::Running], true)) {
            $this->markFailed($run);
        }
    }

    private function markFailed(ExportRun $run): void
    {
        $run->update(['status' => ExportRunStatus::Failed, 'finished_at' => now()]);

        ExportFinished::dispatch($run->id);
    }
}
