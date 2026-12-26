<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Says which deal a conversation is about, or none (DES-0012 "Which contact
 * and which deal"). Its entries on the timeline move along. The caller checks
 * that the user may read the conversation and view the deal.
 */
class MoveThread
{
    public function __construct(
        private readonly TimelineTargetRegistry $targets,
        private readonly EmailTimeline $timeline,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @throws ValidationException when the record is of nobody in the conversation
     */
    public function handle(User $actor, EmailThread $thread, ?Model $record): void
    {
        if ($record !== null && ! $this->fits($thread, $record)) {
            throw ValidationException::withMessages(['record' => __('This record belongs to somebody else.')]);
        }

        $before = $thread->only(['context_type', 'context_id']);
        $after = ['context_type' => $record?->getMorphClass(), 'context_id' => $record?->getKey()];

        if ($before === $after) {
            return;
        }

        DB::transaction(function () use ($actor, $thread, $before, $after): void {
            $thread->update($after);
            $thread->unsetRelation('context');
            $this->timeline->move($thread);

            $this->recordAudit->handle(new AuditEntry(
                event: 'communications.email_thread.moved',
                subject: $thread,
                subjectLabel: __('Email conversation'),
                before: $before,
                after: $after,
                actorId: $actor->id,
            ));
        });
    }

    private function fits(EmailThread $thread, Model $record): bool
    {
        $target = $this->targets->forRecord($record);

        return $target !== null
            && ! $target->listsByContact
            && $thread->contacts->contains(fn (Contact $contact): bool => $contact->id === $target->contactIdOf($record));
    }
}
