<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\ListRegistry;
use App\Modules\Platform\Data\AuditEntry;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Models\ExportRun;

/**
 * Audits a finished CSV export as `<record type>.exported`, such as
 * `pipelines.deal.exported`, with what was exported and how many rows
 * (DES-0003 "Audit log", A1).
 */
class RecordListExport
{
    public function __construct(
        private readonly RecordAudit $recordAudit,
        private readonly ListRegistry $lists,
    ) {}

    public function handle(User $user, string $listKey, ListState $state, int $rows, ?ExportRun $run = null): void
    {
        $this->recordAudit->handle(new AuditEntry(
            event: (new ($this->lists->definition($listKey)->model))->getMorphClass().'.exported',
            context: [
                ...$state->toArray(),
                'rows' => $rows,
                ...($run === null ? [] : ['export_run_id' => $run->id]),
            ],
            actorId: $user->id,
        ));
    }
}
