<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Queries\ActiveTemplate;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Communications\Queries\RenderTemplate;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Sends a templated message to a customer (DES-0008 "Sending"): renders it,
 * keeps it, puts it on the timeline and hands it to the queue after the
 * caller's transaction. The caller checks that the sender may send it.
 *
 * A customer who cannot be reached is no error: the returned message is
 * `skipped` and says why. Email only until the SMS adapter exists (plan
 * row 91).
 */
class SendCustomerMessage
{
    /**
     * Timeline entry types.
     */
    public const string EMAIL_SENT = 'communications.email_sent';

    public const string EMAIL_NOT_SENT = 'communications.email_not_sent';

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly ActiveTemplate $activeTemplate,
        private readonly ContactReachability $reachability,
        private readonly RenderTemplate $renderTemplate,
        private readonly RecordTimelineEntry $recordTimelineEntry,
    ) {}

    /**
     * @return CustomerMessage The message with this idempotency key when there is one already
     *
     * @throws InvalidArgumentException when no module registered the template, or a record it needs is missing
     */
    public function handle(OutgoingMessage $message): CustomerMessage
    {
        $sent = $message->idempotencyKey === null ? null : CustomerMessage::query()->where('idempotency_key', $message->idempotencyKey)->first();

        if ($sent !== null) {
            return $sent;
        }

        $label = $this->templates->get($message->template)->label;
        $text = $this->activeTemplate->find($message->template, ChannelType::Email);
        $refusal = match (true) {
            $text === null => __('The message template is switched off or has no text.'),
            ! $this->reachability->isReachable($message->contact) => __('The contact has no email address.'),
            default => null,
        };

        $content = $text === null || $refusal !== null
            ? ['subject' => null, 'body' => '', 'to_address' => null, 'status' => MessageStatus::Skipped, 'error' => $refusal]
            : $this->content($message, $text);

        return DB::transaction(function () use ($message, $content, $label): CustomerMessage {
            $attributes = [
                ...$content,
                'template_key' => $message->template,
                'channel' => ChannelType::Email,
                'contact_id' => $message->contact->id,
                'context_type' => $message->context?->getMorphClass(),
                'context_id' => $message->context?->getKey(),
                'about_type' => $message->subject->getMorphClass(),
                'about_id' => $message->subject->getKey(),
                'sent_by' => $message->sender?->id,
            ];

            // Two callers with the same key at once: the second gets the message of the first.
            $stored = $message->idempotencyKey === null
                ? CustomerMessage::query()->create($attributes)
                : CustomerMessage::query()->createOrFirst(['idempotency_key' => $message->idempotencyKey], $attributes);

            if (! $stored->wasRecentlyCreated) {
                return $stored;
            }

            $this->recordOnTimeline($message, $stored, $label);

            if ($stored->status === MessageStatus::Queued) {
                SendCustomerEmail::dispatch($stored->id)->afterCommit();
            }

            return $stored;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function content(OutgoingMessage $message, MessageTemplate $text): array
    {
        $rendered = $this->renderTemplate->handle($message->template, ChannelType::Email, $text->subject, $text->body, [
            ...$this->templates->get($message->template)->recordsFor($message->subject),
            ...$message->records,
            'contact' => $message->contact,
        ], note: $message->note);

        return [
            'to_address' => trim((string) $message->contact->email),
            'subject' => mb_substr((string) $rendered->subject, 0, MessageTemplateRules::SUBJECT_MAX),
            'body' => $rendered->text,
            'html' => $rendered->html,
            'attachments' => $message->attachments === [] ? null : array_map(fn (MessageAttachment $file): array => ['path' => $file->path, 'name' => $file->name], $message->attachments),
            'status' => MessageStatus::Queued,
        ];
    }

    /**
     * Only an email a person sent counts as contacting the customer (K7).
     */
    private function recordOnTimeline(OutgoingMessage $message, CustomerMessage $stored, string $label): void
    {
        $isSkipped = $stored->status === MessageStatus::Skipped;

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $isSkipped ? self::EMAIL_NOT_SENT : self::EMAIL_SENT,
            subject: $stored,
            summary: $isSkipped
                ? __(':message not sent. :reason', ['message' => $label, 'reason' => $stored->error])
                : __('Email sent: :subject', ['subject' => $stored->subject]),
            context: $message->context,
            contactId: $stored->contact_id,
            actor: $message->sender,
            properties: ['template' => $stored->template_key],
            countsAsContact: ! $isSkipped && $message->sender !== null,
        ));
    }
}
