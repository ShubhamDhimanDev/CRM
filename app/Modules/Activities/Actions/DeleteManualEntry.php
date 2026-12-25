<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Soft-deletes a note or call log and audits what it said (K17), so the
 * timeline hides it while the audit log keeps who removed what. Deleting a
 * call log leaves the deal's `first_contacted_at` as it is.
 */
class DeleteManualEntry
{
    public function __construct(
        private readonly ManualEntryRules $rules,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException keyed `entry` for another type or a deleted entry
     */
    public function handle(?User $actor, Activity $entry, string $type): void
    {
        DB::transaction(function () use ($actor, $entry, $type): void {
            $entry = Activity::query()->withTrashed()->lockForUpdate()->findOrFail($entry->id);
            $this->rules->ensureType($entry, $type);

            $entry->delete();

            $this->recordAudit->handle(new AuditEntry(
                event: Activity::ALIAS.'.deleted',
                subject: $entry,
                subjectLabel: $type === ManualEntryRules::NOTE ? __('Note') : __('Call log'),
                before: ['type' => $entry->type, 'summary' => $entry->summary, 'body' => $entry->body],
                actorId: $actor?->id,
            ));
        });
    }
}
