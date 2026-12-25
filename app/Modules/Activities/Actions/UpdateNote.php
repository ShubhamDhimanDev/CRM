<?php

namespace App\Modules\Activities\Actions;

use App\Models\User;
use App\Modules\Activities\Models\Activity;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the text of a note, audited with the old and new text (K17). The
 * policy allows the author, or anyone with `activities.note.manage`.
 */
class UpdateNote
{
    public function __construct(
        private readonly ManualEntryRules $rules,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException keyed `body` or `entry`
     */
    public function handle(?User $actor, Activity $note, ?string $body): Activity
    {
        $body = (string) $this->rules->body($body, isRequired: true);

        return DB::transaction(function () use ($actor, $note, $body): Activity {
            $note = Activity::query()->withTrashed()->lockForUpdate()->findOrFail($note->id);
            $this->rules->ensureType($note, ManualEntryRules::NOTE);

            if ($note->body === $body) {
                return $note;
            }

            $before = $note->body;
            $note->body = $body;
            $note->summary = $this->rules->summaryOf($body);
            $note->save();

            $this->recordAudit->handle(new AuditEntry(
                event: Activity::ALIAS.'.updated',
                subject: $note,
                subjectLabel: __('Note'),
                before: ['body' => $before],
                after: ['body' => $body],
                actorId: $actor?->id,
            ));

            return $note;
        });
    }
}
