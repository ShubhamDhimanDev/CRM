<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\EmailAttachment;
use App\Modules\Communications\Data\EmailEnvelope;
use App\Modules\Communications\Data\FetchedEmail;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Events\InboundEmailReceived;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Queries\MatchParticipants;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Logs one email of a mailbox, when it is with a contact (DES-0012
 * "Reading", E3). Of any other email only the envelope is read, and nothing
 * of it is kept.
 *
 * The same email again changes nothing. An email the CRM sent itself is
 * found by its reference and gets what only the provider knows: its headers
 * and the parts of its files.
 */
class StoreEmail
{
    public function __construct(
        private readonly MatchParticipants $matchParticipants,
        private readonly TimelineTargetRegistry $targets,
        private readonly EmailTimeline $timeline,
        private readonly EmailFiles $files,
    ) {}

    /**
     * @param  string  $id  The provider's id of the email
     * @return Email|null Null when it is not logged
     *
     * @throws MailboxFailed
     */
    public function handle(Mailbox $mailbox, MailboxProvider $provider, string $id): ?Email
    {
        $stored = Email::query()->where('mailbox_id', $mailbox->id)->where('provider_message_id', $id)->first();

        if ($stored !== null && $stored->reply_headers !== null) {
            return $stored;
        }

        $envelope = $provider->envelope($mailbox->user_id, $id);

        if ($envelope === null || $envelope->isIgnored) {
            return null;
        }

        $stored ??= $this->writtenHere($mailbox, $envelope);

        if ($stored !== null) {
            $fetched = $provider->email($mailbox->user_id, $id);

            return $fetched === null ? $stored : $this->complete($stored, $fetched);
        }

        if ($envelope->occurredAt->lessThan($mailbox->connected_at)) {
            return null;
        }

        $contacts = $this->matchParticipants->handle($mailbox, $envelope->participants());

        if ($contacts === []) {
            return null;
        }

        $fetched = $provider->email($mailbox->user_id, $id);

        return $fetched === null ? null : DB::transaction(function () use ($mailbox, $fetched, $contacts): ?Email {
            $contacts = $this->notErased($contacts);

            return $contacts === [] ? null : $this->store($mailbox, $fetched, $contacts);
        });
    }

    /**
     * Without contacts erased since they were found (DES-0013); the lock has
     * erasing wait for this email, so that it finds it.
     *
     * @param  non-empty-list<Contact>  $contacts
     * @return list<Contact>
     */
    private function notErased(array $contacts): array
    {
        $kept = Contact::query()
            ->whereKey(array_map(fn (Contact $contact): int => $contact->id, $contacts))
            ->whereNull('erased_at')
            ->sharedLock()
            ->pluck('id')
            ->all();

        return array_values(array_filter($contacts, fn (Contact $contact): bool => in_array($contact->id, $kept, true)));
    }

    /**
     * The email the composer stored, when this is the one it sent.
     */
    private function writtenHere(Mailbox $mailbox, EmailEnvelope $envelope): ?Email
    {
        if (! $envelope->isSent || $envelope->reference === null) {
            return null;
        }

        return Email::query()
            ->where('mailbox_id', $mailbox->id)
            ->where('idempotency_key', $envelope->reference)
            ->whereNull('reply_headers')
            ->first();
    }

    private function complete(Email $email, FetchedEmail $fetched): Email
    {
        $envelope = $fetched->envelope;
        $kept = $email->attachments ?? [];

        DB::transaction(function () use ($email, $fetched, $envelope): void {
            $email->update([
                'provider_message_id' => $envelope->id,
                'status' => EmailStatus::Sent,
                'error' => null,
                'attempted_at' => null,
                'message_id_hash' => Email::hashOf($envelope->messageId),
                'reply_headers' => $this->replyHeaders($envelope),
                'attachments' => $this->attachments($fetched),
                'occurred_at' => $envelope->occurredAt,
            ]);

            $this->nameThread($email->thread, $envelope->threadId);
        });

        $this->files->delete($kept);

        return $email;
    }

    /**
     * @param  non-empty-list<Contact>  $contacts
     */
    private function store(Mailbox $mailbox, FetchedEmail $fetched, array $contacts): Email
    {
        $envelope = $fetched->envelope;
        $isSent = $envelope->isSent || $envelope->from?->normalized() === $mailbox->address;
        $thread = $this->threadFor($mailbox, $envelope, $contacts);

        $email = Email::query()->createOrFirst(['mailbox_id' => $mailbox->id, 'provider_message_id' => $envelope->id], [
            'email_thread_id' => $thread->id,
            'message_id_hash' => Email::hashOf($envelope->messageId),
            'direction' => $isSent ? EmailDirection::Outbound : EmailDirection::Inbound,
            'from' => $envelope->from?->toArray(),
            'to' => EmailAddress::listToArray($envelope->to),
            'cc' => EmailAddress::listToArray($envelope->cc),
            'bcc' => EmailAddress::listToArray($envelope->bcc),
            'reply_headers' => $this->replyHeaders($envelope),
            'text' => $this->cut($fetched->text),
            'html' => $this->cut($fetched->html),
            'is_cut' => max(strlen((string) $fetched->text), strlen((string) $fetched->html)) > Email::TEXT_MAX,
            'attachments' => $this->attachments($fetched),
            'is_automatic' => $envelope->isAutomatic,
            'status' => $isSent ? EmailStatus::Sent : null,
            'sent_by' => $isSent ? $mailbox->user_id : null,
            'occurred_at' => $envelope->occurredAt,
        ]);

        if (! $email->wasRecentlyCreated) {
            return $email;
        }

        if ($thread->last_email_at->lessThan($email->occurred_at)) {
            $thread->update(['last_email_at' => $email->occurred_at]);
        }

        $contactId = $this->contactFor($thread, $contacts);
        $isFromColleague = ! $isSent && $this->matchParticipants->isColleague($envelope->from);

        if (! $isFromColleague && ! $this->isOnTimeline($email, $thread)) {
            $this->timeline->record($email, $thread, $contactId, $isSent ? $mailbox->user : null);
        }

        if (! $isSent && ! $isFromColleague) {
            DB::afterCommit(fn () => InboundEmailReceived::dispatch($email->id, $thread->id, $contactId, $thread->context_type, $thread->context_id, $email->is_automatic));
        }

        return $email;
    }

    /**
     * A known conversation keeps its contacts and its deal. A new one is
     * about the only open deal of its contacts, if there is just one.
     *
     * @param  non-empty-list<Contact>  $contacts
     */
    private function threadFor(Mailbox $mailbox, EmailEnvelope $envelope, array $contacts): EmailThread
    {
        $ids = array_map(fn (Contact $contact): int => $contact->id, $contacts);
        $open = $this->targets->openRecordsOf($ids);
        $about = count($open) === 1 ? $open[0] : null;

        $thread = EmailThread::query()->createOrFirst(['mailbox_id' => $mailbox->id, 'provider_thread_id' => $envelope->threadId], [
            'subject' => $envelope->subject === null ? null : Str::limit($envelope->subject, EmailThread::SUBJECT_MAX, ''),
            'context_type' => $about?->getMorphClass(),
            'context_id' => $about?->getKey(),
            'last_email_at' => $envelope->occurredAt,
        ]);

        if ($thread->wasRecentlyCreated) {
            $thread->contacts()->attach(array_values(array_unique($ids)));
        }

        return $thread;
    }

    /**
     * Whose timeline shows it: a participant the conversation belongs to.
     *
     * @param  non-empty-list<Contact>  $contacts
     */
    private function contactFor(EmailThread $thread, array $contacts): int
    {
        $known = $thread->contacts()->get()->map(fn (Contact $contact): int => $contact->id)->all();

        foreach ($contacts as $contact) {
            if (in_array($contact->id, $known, true)) {
                return $contact->id;
            }
        }

        return array_first($known) ?? $contacts[0]->id;
    }

    /**
     * An email two colleagues got has one entry, that of the first copy.
     */
    private function isOnTimeline(Email $email, EmailThread $thread): bool
    {
        return $email->message_id_hash !== null && Email::query()
            ->where('message_id_hash', $email->message_id_hash)
            ->whereKeyNot($email->id)
            ->whereHas('thread', fn (Builder $threads) => $threads
                ->where('is_private', false)
                ->where('context_type', $thread->context_type)
                ->where('context_id', $thread->context_id))
            ->exists();
    }

    /**
     * Gives a conversation that began in the CRM its id at the provider.
     */
    public function nameThread(EmailThread $thread, string $providerThreadId): void
    {
        $isTaken = EmailThread::query()->where('mailbox_id', $thread->mailbox_id)->where('provider_thread_id', $providerThreadId)->exists();

        if ($thread->provider_thread_id === null && ! $isTaken) {
            $thread->update(['provider_thread_id' => $providerThreadId]);
        }
    }

    /**
     * @return array{message_id: string|null, references: string|null, reply_to: list<array{address: string, name: string|null}>}
     */
    private function replyHeaders(EmailEnvelope $envelope): array
    {
        return ['message_id' => $envelope->messageId, 'references' => $envelope->references, 'reply_to' => EmailAddress::listToArray($envelope->replyTo)];
    }

    /**
     * @return list<array{id: string, name: string, type: string, size: int, content_id: string|null}>|null
     */
    private function attachments(FetchedEmail $fetched): ?array
    {
        return $fetched->attachments === [] ? null : array_map(fn (EmailAttachment $file): array => $file->toArray(), $fetched->attachments);
    }

    private function cut(?string $text): ?string
    {
        return $text === null || $text === '' ? null : mb_strcut($text, 0, Email::TEXT_MAX, 'UTF-8');
    }
}
