<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Illuminate\Support\Facades\DB;

/**
 * Hides a conversation from everybody but the owner of the mailbox, or shows
 * it again (DES-0012 question 1). The caller checks that the user is that
 * owner.
 */
class SetThreadPrivate
{
    public function __construct(
        private readonly EmailTimeline $timeline,
        private readonly RecordAudit $recordAudit,
    ) {}

    public function handle(User $actor, EmailThread $thread, bool $isPrivate): void
    {
        if ($thread->is_private === $isPrivate) {
            return;
        }

        DB::transaction(function () use ($actor, $thread, $isPrivate): void {
            $thread->update(['is_private' => $isPrivate]);
            $this->timeline->rewrite($thread);

            $this->recordAudit->handle(new AuditEntry(
                event: 'communications.email_thread.privacy_changed',
                subject: $thread,
                subjectLabel: __('Email conversation'),
                before: ['is_private' => ! $isPrivate],
                after: ['is_private' => $isPrivate],
                actorId: $actor->id,
            ));
        });
    }
}
