<?php

namespace App\Modules\Communications\Queries;

use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Enums\MailboxStatus;
use App\Modules\Communications\Models\Mailbox;
use Illuminate\Database\Eloquent\Model;

/**
 * The connected mailbox of a user, or of whoever works on a record.
 */
class MailboxOf
{
    public function __construct(private readonly TimelineTargetRegistry $targets) {}

    public function user(int $userId): ?Mailbox
    {
        return Mailbox::query()->with('user')->where('user_id', $userId)->where('status', MailboxStatus::Active)->latest('id')->first();
    }

    /**
     * Where answers about a record go (DES-0012 question 7): the mailbox of
     * its owner, who still has to be active.
     */
    public function ownerOf(?Model $record): ?Mailbox
    {
        $ownerId = $record === null ? null : $this->targets->forRecord($record)?->ownerIdOf($record);
        $mailbox = $ownerId === null ? null : $this->user($ownerId);

        return $mailbox?->user->deactivated_at === null ? $mailbox : null;
    }
}
