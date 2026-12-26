<?php

namespace App\Modules\Communications\Actions;

use App\Models\User;
use App\Modules\Activities\Contracts\TimelineTargetRegistry;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\WrittenEmail;
use App\Modules\Communications\Enums\EmailDirection;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Jobs\SendMailboxEmail;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Models\EmailThread;
use App\Modules\Communications\Models\Mailbox;
use App\Modules\Communications\Queries\MailboxOf;
use App\Modules\Communications\Queries\MailboxProviders;
use App\Modules\Communications\Queries\MatchParticipants;
use App\Modules\Contacts\Actions\EnsureContactNotErased;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends an email a user wrote, from their own mailbox (DES-0012 "Writing").
 * It is stored and put on the timeline at once and sent in the background;
 * the same key is sent once.
 *
 * Without a working mailbox it is refused: it never goes out through the
 * mail server of the install instead. The caller checks that the user may
 * write emails and see the record or the conversation.
 */
class SendUserEmail
{
    public function __construct(
        private readonly MailboxOf $mailboxOf,
        private readonly MailboxProviders $providers,
        private readonly MatchParticipants $matchParticipants,
        private readonly TimelineTargetRegistry $targets,
        private readonly EmailTimeline $timeline,
        private readonly EmailFiles $files,
        private readonly EnsureContactNotErased $ensureNotErased,
    ) {}

    /**
     * Starts a conversation about a contact or a deal.
     *
     * @throws ValidationException when it cannot be sent
     */
    public function start(User $actor, Model $record, Contact $contact, WrittenEmail $written): Email
    {
        $mailbox = $this->mailboxFor($actor);

        return $this->send($actor, $mailbox, $written, function (CarbonImmutable $now) use ($mailbox, $record, $contact, $written): array {
            $this->ensureNotErased->handle($contact->id, 'to');
            $others = $this->matchParticipants->handle($mailbox, [...$written->to, ...$written->cc]);
            $about = $this->aboutFor($record, $contact);

            $thread = EmailThread::query()->create([
                'mailbox_id' => $mailbox->id,
                'subject' => Str::limit((string) $written->subject, EmailThread::SUBJECT_MAX, ''),
                'context_type' => $about?->getMorphClass(),
                'context_id' => $about?->getKey(),
                'last_email_at' => $now,
            ]);
            $thread->contacts()->attach(array_values(array_unique([$contact->id, ...array_map(fn (Contact $other): int => $other->id, $others)])));

            return [$thread, $contact->id];
        });
    }

    /**
     * Answers in a conversation of the user's own mailbox.
     *
     * @throws ValidationException when it cannot be sent
     */
    public function answer(User $actor, EmailThread $thread, WrittenEmail $written): Email
    {
        $mailbox = $this->mailboxFor($actor);

        if ($thread->mailbox_id !== $mailbox->id) {
            throw ValidationException::withMessages(['mailbox' => __('This conversation is in another mailbox. Write a new email instead.')]);
        }

        if ($thread->provider_thread_id === null) {
            throw ValidationException::withMessages(['mailbox' => __('The first email of this conversation is not sent yet. Try again in a moment.')]);
        }

        return $this->send($actor, $mailbox, $written, function (CarbonImmutable $now) use ($thread, $mailbox, $written): array {
            $known = $thread->contacts()->get()->map(fn (Contact $contact): int => $contact->id)->all();
            $written = array_map(fn (Contact $contact): int => $contact->id, $this->matchParticipants->handle($mailbox, $written->to));

            $thread->update(['last_email_at' => $now]);

            return [$thread, array_first(array_intersect($written, $known)) ?? array_first($known)];
        });
    }

    /**
     * @throws ValidationException
     */
    private function mailboxFor(User $actor): Mailbox
    {
        $mailbox = $this->mailboxOf->user($actor->id);

        if ($mailbox === null || $this->providers->working($mailbox) === null) {
            throw ValidationException::withMessages(['mailbox' => __('Your mailbox is not connected. Connect it under Settings, Mailbox.')]);
        }

        return $mailbox;
    }

    /**
     * @param  Closure(CarbonImmutable): array{EmailThread, int|null}  $thread  The conversation, and the contact whose timeline shows the email
     *
     * @throws ValidationException when the key was used in another mailbox
     */
    private function send(User $actor, Mailbox $mailbox, WrittenEmail $written, Closure $thread): Email
    {
        $sent = $this->sentBefore($mailbox, $written->key);

        if ($sent !== null) {
            return $sent;
        }

        $files = $this->files->store($written->files);

        try {
            return DB::transaction(function () use ($actor, $mailbox, $written, $thread, $files): Email {
                $now = CarbonImmutable::now()->startOfSecond();
                [$conversation, $contactId] = $thread($now);

                $email = Email::query()->create([
                    'email_thread_id' => $conversation->id,
                    'mailbox_id' => $mailbox->id,
                    'direction' => EmailDirection::Outbound,
                    'from' => (new EmailAddress($mailbox->address, $actor->name))->toArray(),
                    'to' => EmailAddress::listToArray($written->to),
                    'cc' => EmailAddress::listToArray($written->cc),
                    'text' => $written->text,
                    'attachments' => $files === [] ? null : $files,
                    'status' => EmailStatus::Queued,
                    'idempotency_key' => $written->key,
                    'sent_by' => $actor->id,
                    'occurred_at' => $now,
                ]);

                if ($contactId !== null) {
                    $this->timeline->record($email, $conversation, $contactId, $actor);
                }

                SendMailboxEmail::dispatch($email->id)->afterCommit();

                return $email;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // A double click: the other one came first.
            $this->files->delete($files);

            return $this->sentBefore($mailbox, $written->key) ?? throw $exception;
        } catch (Throwable $exception) {
            $this->files->delete($files);

            throw $exception;
        }
    }

    /**
     * @throws ValidationException
     */
    private function sentBefore(Mailbox $mailbox, string $key): ?Email
    {
        $email = Email::query()->where('idempotency_key', $key)->first();

        if ($email !== null && $email->mailbox_id !== $mailbox->id) {
            throw ValidationException::withMessages(['key' => __('This email cannot be sent. Write it again.')]);
        }

        return $email;
    }

    /**
     * The record itself, or for a contact their only open deal.
     */
    private function aboutFor(Model $record, Contact $contact): ?Model
    {
        if ($this->targets->forRecord($record)?->listsByContact === false) {
            return $record;
        }

        $open = $this->targets->openRecordsOf([$contact->id]);

        return count($open) === 1 ? $open[0] : null;
    }
}
