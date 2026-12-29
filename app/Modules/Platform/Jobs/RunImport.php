<?php

namespace App\Modules\Platform\Jobs;

use App\Modules\Platform\Actions\FinishImport;
use App\Modules\Platform\Actions\ImportRules;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Data\Csv;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Queries\ImportFile;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Imports the next part of a file (DES-0007 "Importers", #14) and queues
 * itself again for the rest, so that other queues of the same worker get
 * their turn and no job reaches the worker's time limit.
 *
 * `processed_rows` counts up with every row, so a retry goes on at the row
 * it stopped at. A row that fails each time for a technical reason is
 * rejected and the import goes on; when the next row does the same, the
 * cause is not the row and the import fails.
 */
class RunImport implements ShouldQueue
{
    use Queueable;

    /**
     * Rows handled by one job at most.
     */
    public const int CHUNK = 500;

    /**
     * Seconds after which a job leaves the rest to the next one. A small install
     * has one worker for every queue, so this is how long an alert about a new
     * lead may have to wait; it has 10 seconds in all (REQ-0001 #24).
     */
    private const int TIME_BUDGET = 5;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * @param  bool  $followsBrokenRow  Whether the row before it was rejected for a technical reason
     */
    public function __construct(
        public int $importRunId,
        public bool $followsBrokenRow = false,
    ) {
        $this->onQueue(QueueName::Imports->value);
        $this->afterCommit();
    }

    public function handle(ImporterRegistry $importers, ImportRules $rules, ImportFile $file, FinishImport $finishImport): void
    {
        $run = ImportRun::query()->with('starter')->find($this->importRunId);

        if ($run === null || ! in_array($run->status, [ImportRunStatus::Queued, ImportRunStatus::Running], true)) {
            return;
        }

        $user = $run->starter;
        $importer = $user->deactivated_at === null ? $importers->getFor($user, $run->importer) : null;

        if ($importer === null) {
            $finishImport->handle($run, ImportRunStatus::Failed, __('The user who started the import may no longer import.'));

            return;
        }

        if (! $run->hasFile()) {
            $finishImport->handle($run, ImportRunStatus::Failed, __('The uploaded file is no longer there.'));

            return;
        }

        $path = (string) $run->file_path;
        $columns = $file->headers($path);

        try {
            $mapping = $rules->mapping($importer, $user, count($columns), $run->mapping ?? []);
            $options = $rules->options($importer, $run->options ?? []);
        } catch (ValidationException $exception) {
            $finishImport->handle($run, ImportRunStatus::Failed, $exception->getMessage());

            return;
        }

        if (! $this->markRunning($run)) {
            return;
        }

        $report = $this->openReport($run, $columns);
        $stopAt = microtime(true) + self::TIME_BUDGET;
        $handled = 0;

        try {
            foreach ($file->rows($path)->skip($run->processed_rows) as $number => $cells) {
                if ($handled === self::CHUNK || microtime(true) >= $stopAt) {
                    self::dispatch($run->id);

                    return;
                }

                $position = $run->processed_rows + $handled;
                $isBroken = false;

                try {
                    $result = $this->import($importer, new ImportRow(
                        key: "import:{$run->id}:{$position}",
                        values: $this->values($mapping, $cells),
                        cells: $this->named($columns, $cells),
                        options: $options,
                        user: $user,
                    ));
                } catch (Throwable $exception) {
                    if ($handled > 0 || $this->followsBrokenRow || $this->attempts() < $this->tries) {
                        throw $exception;
                    }

                    report($exception);
                    $isBroken = true;
                    $result = ImportRowResult::rejected(__('This row could not be imported because of a technical problem.'));
                }

                Csv::put($report, array_map(Csv::escaped(...), [
                    (string) $number,
                    __($result->outcome->label()),
                    $result->reason,
                    ...array_slice(array_pad($cells, count($columns), ''), 0, count($columns)),
                ]));

                if (! $this->countRow($run, $position, $result)) {
                    return;
                }

                $handled++;

                if ($isBroken) {
                    self::dispatch($run->id, followsBrokenRow: true);

                    return;
                }
            }
        } finally {
            fclose($report);
        }

        $finishImport->handle($run, ImportRunStatus::Completed);
    }

    /**
     * The last try failed, or the worker gave up on the job.
     */
    public function failed(?Throwable $exception): void
    {
        $run = ImportRun::query()->find($this->importRunId);

        if ($run !== null) {
            app(FinishImport::class)->handle($run, ImportRunStatus::Failed, __('The import stopped because of a technical problem.'));
        }
    }

    /**
     * @throws Throwable
     */
    private function import(Importer $importer, ImportRow $row): ImportRowResult
    {
        try {
            return $importer->import($row);
        } catch (ValidationException $exception) {
            return ImportRowResult::rejected(implode(' ', array_unique($exception->validator->errors()->all())));
        }
    }

    /**
     * Whether the run is still wanted; it may have been cancelled meanwhile.
     */
    private function markRunning(ImportRun $run): bool
    {
        if ($run->status === ImportRunStatus::Running) {
            return true;
        }

        $changes = [
            'status' => ImportRunStatus::Running,
            'started_at' => $run->started_at ?? now(),
            'report_path' => $run->report_path ?? preg_replace('/\.csv$/', '-report.csv', (string) $run->file_path),
        ];

        if (ImportRun::query()->whereKey($run->id)->where('status', ImportRunStatus::Queued)->update($changes) === 0) {
            return false;
        }

        $run->forceFill($changes)->syncOriginal();

        return true;
    }

    /**
     * Counts a handled row. False when the job has to stop: the run was
     * cancelled, or another job counted this row.
     */
    private function countRow(ImportRun $run, int $position, ImportRowResult $result): bool
    {
        $atPosition = fn (): Builder => ImportRun::query()->whereKey($run->id)->where('processed_rows', $position);
        $column = $result->outcome->countColumn();
        $progress = ['processed_rows' => $position + 1];

        if ($atPosition()->where('status', ImportRunStatus::Running)->increment($column, 1, $progress) === 1) {
            return true;
        }

        // Cancelled while the row was imported: it still counts.
        $atPosition()->increment($column, 1, $progress);

        return false;
    }

    /**
     * The report, opened at its end; a new one gets the column names.
     *
     * @param  list<string>  $columns
     * @return resource
     */
    private function openReport(ImportRun $run, array $columns)
    {
        $path = Storage::disk(ImportRun::DISK)->path((string) $run->report_path);
        $isNew = ! file_exists($path);
        $stream = fopen($path, 'ab');

        if ($stream === false) {
            throw new RuntimeException('The import report cannot be written.');
        }

        if ($isNew) {
            fwrite($stream, Csv::BYTE_ORDER_MARK);
            Csv::put($stream, array_map(Csv::escaped(...), [__('Row'), __('Result'), __('Reason'), ...$columns]));
        }

        return $stream;
    }

    /**
     * The filled cells by the field their column is mapped to.
     *
     * @param  array<int, string>  $mapping
     * @param  list<string>  $cells
     * @return array<string, non-empty-list<string>>
     */
    private function values(array $mapping, array $cells): array
    {
        $values = [];

        foreach ($mapping as $position => $field) {
            $cell = $cells[$position] ?? '';

            if ($cell !== '') {
                $values[$field][] = $cell;
            }
        }

        return $values;
    }

    /**
     * The filled cells by column name.
     *
     * @param  list<string>  $columns
     * @param  list<string>  $cells
     * @return array<string, string>
     */
    private function named(array $columns, array $cells): array
    {
        $named = [];

        foreach ($columns as $position => $column) {
            $cell = $cells[$position] ?? '';

            if ($cell !== '') {
                $named[$column] = $cell;
            }
        }

        return $named;
    }
}
