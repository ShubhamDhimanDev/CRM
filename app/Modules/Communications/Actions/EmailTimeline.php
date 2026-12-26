<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\ChangeTimelineEntries;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;

/**
 * What the timeline says about the emails of a mailbox (DES-0012 "Which
 * contact and which deal"): one entry per email, on the contact and the deal.
 * Of a private conversation it says only that there was an email.
 */
class EmailTimeline
{
    public const string RECEIVED = 'communications.email_received';

    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly ChangeTimelineEntries $changeTimelineEntries,
    ) {}

    /**
     * An email that was received or sent. Only one a person sent counts as
     * contacting the customer (E7).
     */
    public function record(Email $email, EmailThread $thread, int $contactId, ?User $sender = null): void
    {
        $isSent = $email->direction === EmailDirection::Outbound;

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $isSent ? SendCustomerMessage::EMAIL_SENT : self::RECEIVED,
            subject: $email,
            summary: $this->line($email, $thread),
            context: $thread->context,
            contactId: $contactId,
            actor: $sender,
            properties: ['thread' => $thread->id],
            occurredAt: $email->occurred_at,
            countsAsContact: $isSent && ! $email->is_automatic,
        ));
    }

    public function recordFailure(Email $email, EmailThread $thread, ?int $contactId): void
    {
        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: SendCustomerMessage::EMAIL_NOT_SENT,
            subject: $email,
            summary: $this->failureLine($email, $thread),
            context: $thread->context,
            contactId: $contactId,
            actor: $email->sender,
            properties: ['thread' => $thread->id],
        ));
    }

    /**
     * After a conversation was made private or public again.
     */
    public function rewrite(EmailThread $thread): void
    {
        foreach ($thread->emails()->select(['id', 'direction', 'error'])->lazyById() as $email) {
            $type = $email->direction === EmailDirection::Outbound ? SendCustomerMessage::EMAIL_SENT : self::RECEIVED;
            $this->changeTimelineEntries->summarise($email, $type, $this->line($email, $thread));

            if ($email->direction === EmailDirection::Outbound) {
                $this->changeTimelineEntries->summarise($email, SendCustomerMessage::EMAIL_NOT_SENT, $this->failureLine($email, $thread));
            }
        }
    }

    /**
     * After a conversation was moved to another deal, or to none.
     */
    public function move(EmailThread $thread): void
    {
        $ids = array_values($thread->emails()->select('id')->get()->map(fn (Email $email): int => $email->id)->all());

        $this->changeTimelineEntries->move(Email::ALIAS, $ids, $thread->context);
    }

    private function line(Email $email, EmailThread $thread): string
    {
        return match (true) {
            $thread->is_private => __('Private email'),
            $email->direction === EmailDirection::Outbound => __('Email sent: :subject', ['subject' => $this->subject($thread)]),
            default => __('Email received: :subject', ['subject' => $this->subject($thread)]),
        };
    }

    private function failureLine(Email $email, EmailThread $thread): string
    {
        return $thread->is_private
            ? __('Private email not delivered')
            : __('Email not delivered: :subject. :reason', ['subject' => $this->subject($thread), 'reason' => (string) $email->error]);
    }

    private function subject(EmailThread $thread): string
    {
        return $thread->subject ?? __('(no subject)');
    }
}
