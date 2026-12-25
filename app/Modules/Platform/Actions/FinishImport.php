<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Contracts\ImporterRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Enums\ImportRunStatus;
use App\Modules\Platform\Events\ImportFinished;
use App\Modules\Platform\Models\ImportRun;
use Illuminate\Support\Facades\DB;

/**
 * Closes an import as completed, failed or cancelled (DES-0007 "Importers",
 * #14). One that handled any row is audited with its counts as
 * `<record type>.imported`, such as `contacts.contact.imported`. A run that
 * is closed already stays as it is.
 */
class FinishImport
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly ImporterRegistry $importers,
    ) {}

    /**
     * @return bool Whether this call closed it
     */
    public function handle(ImportRun $run, ImportRunStatus $status, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($run, $status, $reason): bool {
            $run = ImportRun::query()->lockForUpdate()->findOrFail($run->id);

            if (! $run->isOpen()) {
                return false;
            }

            $run->update([
                'status' => $status,
                'failure_reason' => $reason === null ? null : mb_substr($reason, 0, 255),
                'finished_at' => now(),
            ]);

            if ($run->processed_rows > 0) {
                $this->recordAudit->handle(new AuditEntry(
                    event: ($this->importers->get($run->importer)?->recordType() ?? ImportRun::ALIAS).'.imported',
                    context: [
                        'import_run_id' => $run->id,
                        'file' => $run->original_filename,
                        'status' => $status->value,
                        'options' => $run->options,
                        'rows' => $run->total_rows,
                        'processed' => $run->processed_rows,
                        'created' => $run->created_count,
                        'updated' => $run->updated_count,
                        'rejected' => $run->rejected_count,
                    ],
                    actorId: $run->started_by,
                ));
            }

            DB::afterCommit(fn () => ImportFinished::dispatch($run->id));

            return true;
        });
    }
}
