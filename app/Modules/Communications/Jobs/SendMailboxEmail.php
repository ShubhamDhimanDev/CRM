<?php

namespace App\Modules\Communications\Jobs;

use App\Modules\Communications\Actions\EmailFiles;
use App\Modules\Communications\Actions\MarkEmailFailed;
use App\Modules\Communications\Actions\MarkEmailSent;
use App\Modules\Communications\Contracts\MailboxFailed;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Communications\Data\EmailAddress;
use App\Modules\Communications\Data\OutgoingEmail;
use App\Modules\Communications\Enums\EmailStatus;
use App\Modules\Communications\Models\Email;
use App\Modules\Communications\Queries\MailboxProviders;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one email a user wrote, from their mailbox (DES-0012 "Writing").
 *
 * An email never goes out twice. `attempted_at` is written before the
 * provider is asked; when no clear answer comes, or the worker stops, the
 * next try looks for the email in the mailbox instead of sending it again,
 * and gives up when it is not there after a while.
 */
class SendMailboxEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 12;

    /**
     * Below `retry_after` of the queue connection.
     */
    public int $timeout = 85;

    private const int RETRY_SECONDS = 60;

    /**
     * How long an email without an answer is looked for.
     */
    private const int LOOK_MINUTES = 10;

    /**
     * Message ids of a long conversation that go along.
     */
    private const int MAX_REFERENCES = 20;

    public function __construct(public int $emailId)
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping("mailbox-email:{$this->emailId}"))->releaseAfter(self::RETRY_SECONDS)->expireAfter($this->timeout + 5)];
    }

    public function handle(MailboxProviders $providers, EmailFiles $files, MarkEmailSent $markEmailSent): void
    {
        $email = Email::query()->with(['mailbox.user', 'thread'])->find($this->emailId);

        if ($email === null || $email->status !== EmailStatus::Queued) {
            return;
        }

        if (! $email->mailbox->isActive()) {
            $this->fail(new MailboxFailed(__('The mailbox is no longer connected.')));

            return;
        }

        $provider = $providers->working($email->mailbox);

        if ($provider === null) {
            $this->tryLater(new MailboxFailed(__('The mailbox could not be used.')));

            return;
        }

        if ($email->attempted_at !== null) {
            $this->lookFor($email, $email->attempted_at, $provider, $markEmailSent);

            return;
        }

        foreach ($files->kept($email->attachments ?? []) as $file) {
            if (! Storage::disk(StoreDocument::DISK)->exists($file->path)) {
                $this->fail(new MailboxFailed(__('The attachment :name could not be found.', ['name' => $file->name])));

                return;
            }
        }

        $outgoing = $this->outgoing($email, $files);
        $email->update(['attempted_at' => CarbonImmutable::now()]);

        try {
            $sent = $provider->send($email->mailbox->user_id, $outgoing);
        } catch (MailboxFailed $exception) {
            if (! $exception->isOutcomeUnknown) {
                $email->update(['attempted_at' => null]);
            }

            if ($exception->canRetry || $exception->isOutcomeUnknown) {
                $this->tryLater($exception);
            } else {
                $this->fail($exception);
            }

            return;
        }

        $markEmailSent->handle($email, $sent);
    }

    /**
     * After the last try, or at once when another try cannot help.
     */
    public function failed(?Throwable $exception): void
    {
        app(MarkEmailFailed::class)->handle($this->emailId, $exception);
    }

    private function lookFor(Email $email, CarbonImmutable $since, MailboxProvider $provider, MarkEmailSent $markEmailSent): void
    {
        try {
            $sent = $provider->findSent($email->mailbox->user_id, (string) $email->idempotency_key, $since->subMinutes(5));
        } catch (MailboxFailed $exception) {
            $this->tryLater($exception);

            return;
        }

        if ($sent !== null) {
            $markEmailSent->handle($email, $sent);
        } elseif ($since->addMinutes(self::LOOK_MINUTES)->isFuture()) {
            $this->tryLater(new MailboxFailed(__('The email could not be sent.')));
        } else {
            $this->fail(new MailboxFailed(__('The email could not be sent.')));
        }
    }

    /**
     * With growing waits, or as long as the provider asked.
     */
    private function tryLater(MailboxFailed $exception): void
    {
        if ($this->attempts() >= $this->tries) {
            $this->fail($exception);

            return;
        }

        $this->release(max($exception->retryAfter ?? 0, self::RETRY_SECONDS * min($this->attempts(), 5)));
    }

    /**
     * An answer names the last email of the conversation and keeps its
     * subject, so that it stays in the conversation everywhere.
     */
    private function outgoing(Email $email, EmailFiles $files): OutgoingEmail
    {
        $earlier = Email::query()->where('email_thread_id', $email->email_thread_id)->whereKeyNot($email->id)->where('id', '<', $email->id);
        $isAnswer = (clone $earlier)->exists();
        $answered = $earlier->whereNotNull('reply_headers')->orderByDesc('occurred_at')->orderByDesc('id')->first()?->reply_headers;
        $subject = $email->thread->subject ?? '';
        $references = [
            ...(preg_split('/\s+/', trim((string) ($answered['references'] ?? '')), flags: PREG_SPLIT_NO_EMPTY) ?: []),
            ...array_filter([$answered['message_id'] ?? null]),
        ];
        $text = (string) $email->text;

        return new OutgoingEmail(
            reference: (string) $email->idempotency_key,
            from: new EmailAddress($email->mailbox->address, $email->mailbox->user->name),
            to: EmailAddress::listFromArray($email->to),
            cc: EmailAddress::listFromArray($email->cc),
            subject: $isAnswer && ! Str::startsWith(mb_strtolower($subject), 're:') ? "Re: {$subject}" : $subject,
            text: $text,
            html: $this->html($text),
            attachments: $files->kept($email->attachments ?? []),
            threadId: $email->thread->provider_thread_id,
            inReplyTo: $answered['message_id'] ?? null,
            references: array_slice($references, -self::MAX_REFERENCES),
        );
    }

    /**
     * The same text with its web addresses as links.
     */
    private function html(string $text): string
    {
        $html = '';

        foreach (preg_split('~(https?://[^\s<>"]+)~i', $text, flags: PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index => $part) {
            $html .= $index % 2 === 0 ? nl2br(e($part), false) : '<a href="'.e($part).'">'.e($part).'</a>';
        }

        return '<div>'.$html.'</div>';
    }
}
