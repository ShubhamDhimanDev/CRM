<?php

namespace App\Modules\Communications\Queries;

use App\Models\User;
use App\Modules\Activities\Data\TimelineTarget;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The email conversations about a deal, or with a contact, the last one
 * first (DES-0012). The caller checks that the user may view the record;
 * private conversations of other users are left out here. No text is read.
 */
class ThreadsOfRecord
{
    public const int PAGE = 10;

    private const int MAX = 200;

    /**
     * @return array{threads: list<array<string, mixed>>, hasMore: bool}
     */
    public function handle(User $user, TimelineTarget $target, Model $record, int $limit): array
    {
        $limit = max(self::PAGE, min($limit, self::MAX));

        $threads = EmailThread::query()
            ->with(['mailbox.user:id,name', 'contacts:contacts.id,display_name'])
            ->withCount(['emails', 'emails as failed_count' => fn (Builder $emails): Builder => $emails->where('status', EmailStatus::Failed)])
            ->where(fn (Builder $query): Builder => $query
                ->where('is_private', false)
                ->orWhereHas('mailbox', fn (Builder $mailbox): Builder => $mailbox->where('user_id', $user->id)))
            ->when(
                $target->listsByContact,
                fn (Builder $query): Builder => $query->whereHas('contacts', fn (Builder $contacts): Builder => $contacts->whereKey($target->contactIdOf($record))),
                fn (Builder $query): Builder => $query->where('context_type', $record->getMorphClass())->where('context_id', $record->getKey()),
            )
            ->orderByDesc('last_email_at')
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        return [
            'threads' => array_values($threads->take($limit)->map(fn (EmailThread $thread): array => [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'isPrivate' => $thread->is_private,
                'lastEmailAt' => $thread->last_email_at->toIso8601String(),
                'emailCount' => $thread->getAttribute('emails_count'),
                'hasFailed' => $thread->getAttribute('failed_count') > 0,
                'mailboxOwner' => $thread->mailbox->user->name,
                'contacts' => $thread->contacts->map(fn (Contact $contact): string => $contact->display_name)->values()->all(),
            ])->all()),
            'hasMore' => $threads->count() > $limit,
        ];
    }
}
