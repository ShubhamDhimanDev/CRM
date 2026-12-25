<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Jobs\RunImport;
use App\Modules\Platform\Models\ImportRun;
use App\Modules\Platform\Queries\ImportFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the column mapping and options of an uploaded file and has a worker
 * import it (DES-0007 "Importers", #14), or lets a failed import go on where
 * it stopped. The caller checks that the run is the user's own and that they
 * may use the importer.
 */
class StartImport
{
    public function __construct(
        private readonly ImportRules $rules,
        private readonly ImportFile $file,
    ) {}

    /**
     * @param  array<array-key, mixed>  $mapping  Field keys by column position; null leaves a column out
     * @param  array<array-key, mixed>  $options
     *
     * @throws ValidationException keyed `import`, `mapping…` or `options.<key>`
     */
    public function handle(ImportRun $run, Importer $importer, array $mapping, array $options): ImportRun
    {
        return $this->queue($run, ImportRunStatus::Mapping, __('This import has already started.'), fn (ImportRun $run): array => [
            'mapping' => $this->rules->mapping($importer, $run->starter, count($this->file->headers((string) $run->file_path)), $mapping),
            'options' => $this->rules->options($importer, $options),
        ]);
    }

    /**
     * @throws ValidationException keyed `import`
     */
    public function resume(ImportRun $run): ImportRun
    {
        return $this->queue($run, ImportRunStatus::Failed, __('Only a failed import can go on.'), fn (): array => [
            'failure_reason' => null,
            'finished_at' => null,
        ]);
    }

    /**
     * @param  callable(ImportRun): array<string, mixed>  $changes
     *
     * @throws ValidationException
     */
    private function queue(ImportRun $run, ImportRunStatus $from, string $refusal, callable $changes): ImportRun
    {
        return DB::transaction(function () use ($run, $from, $refusal, $changes): ImportRun {
            $run = ImportRun::query()->lockForUpdate()->findOrFail($run->id);

            if ($run->status !== $from) {
                throw ValidationException::withMessages(['import' => $refusal]);
            }

            if (! $run->hasFile()) {
                throw ValidationException::withMessages(['import' => __('The uploaded file is no longer there. Upload it again.')]);
            }

            $run->update([...$changes($run), 'status' => ImportRunStatus::Queued]);
            RunImport::dispatch($run->id);

            return $run;
        });
    }
}
