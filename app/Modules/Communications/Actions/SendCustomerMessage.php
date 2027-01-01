<?php

namespace App\Modules\Communications\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Communications\Contracts\TemplateRegistry;
use App\Modules\Communications\Data\MessageAttachment;
use App\Modules\Communications\Data\OutgoingMessage;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Jobs\SendCustomerEmail;
use App\Modules\Communications\Jobs\SendCustomerSms;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Communications\Queries\MessageChannels;
use App\Modules\Communications\Queries\MessageRoutes;
use App\Modules\Communications\Queries\RenderTemplate;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sends a templated message to a customer (DES-0008 "Sending"): renders it,
 * keeps it, puts it on the timeline and hands it to the queue after the
 * caller's transaction. The caller checks that the sender may send it.
 *
 * It goes by email, and by SMS as well when an SMS service is connected, the
 * template has an SMS text and the contact a phone number; by SMS alone
 * without an email address. Each is a message of its own.
 *
 * A customer who cannot be reached, or who unsubscribed when the message is a
 * follow-up, is no error: the returned message is `skipped` and says why.
 */
class SendCustomerMessage
{
    /**
     * Timeline entry types.
     */
    public const string EMAIL_SENT = 'communications.email_sent';

    public const string EMAIL_NOT_SENT = 'communications.email_not_sent';

    public const string SMS_SENT = 'communications.sms_sent';

    public const string SMS_NOT_SENT = 'communications.sms_not_sent';

    /**
     * The width of `customer_messages.idempotency_key`.
     */
    private const int KEY_MAX = 191;

    private const int LINK_TOKEN_LENGTH = 40;

    public function __construct(
        private readonly TemplateRegistry $templates,
        private readonly MessageRoutes $routes,
        private readonly ContactReachability $reachability,
        private readonly RenderTemplate $renderTemplate,
        private readonly MessageChannels $channels,
        private readonly MarketingConsent $marketingConsent,
        private readonly Settings $settings,
        private readonly RecordTimelineEntry $recordTimelineEntry,
    ) {}

    /**
     * @return CustomerMessage The email, or the SMS when there is no email; the one already sent when the idempotency key was used before
     *
     * @throws InvalidArgumentException when no module registered the template, or a record it needs is missing
     */
    public function handle(OutgoingMessage $message): CustomerMessage
    {
        $sent = $this->sentBefore($message->idempotencyKey);

        if ($sent !== null) {
            return $sent;
        }

        $template = $this->templates->get($message->template);
        $label = $template->label;
        $isRefused = $template->isMarketing && ! $this->marketingConsent->allows($message->contact);
        $contents = $isRefused ? [] : array_map(fn (MessageTemplate $text): array => $this->content($message, $text), $this->textsFor($message));

        if ($contents === []) {
            $contents[] = $this->skipped($message, $isRefused);
        }

        return DB::transaction(function () use ($message, $contents, $label): CustomerMessage {
            $stored = array_map(fn (array $content): CustomerMessage => $this->store($message, $content, $label), $contents);

            return $stored[array_key_last($stored)];
        });
    }

    /**
     * @return list<MessageTemplate>
     */
    private function textsFor(OutgoingMessage $message): array
    {
        if ($message->text === null) {
            return $this->routes->to($message->template, $message->contact);
        }

        return $this->reachability->addressFor($message->contact, $message->text->channel) === null ? [] : [
            new MessageTemplate(['channel' => $message->text->channel, 'subject' => $message->text->subject, 'body' => $message->text->body]),
        ];
    }

    private function sentBefore(?string $idempotencyKey): ?CustomerMessage
    {
        if ($idempotencyKey === null) {
            return null;
        }

        return CustomerMessage::query()
            ->whereIn('idempotency_key', array_map(fn (ChannelType $channel): string => $this->keyFor($idempotencyKey, $channel), ChannelType::cases()))
            ->latest('id')
            ->first();
    }

    /**
     * The key of the email is the caller's own; each other channel has one
     * derived from it.
     */
    private function keyFor(string $idempotencyKey, ChannelType $channel): string
    {
        if ($channel === ChannelType::Email) {
            return $idempotencyKey;
        }

        $key = "{$idempotencyKey}:{$channel->value}";

        return strlen($key) <= self::KEY_MAX ? $key : "{$channel->value}:".hash('sha256', $idempotencyKey);
    }

    /**
     * @param  array{channel: ChannelType, status: MessageStatus, ...}  $content
     */
    private function store(OutgoingMessage $message, array $content, string $label): CustomerMessage
    {
        $attributes = [
            ...$content,
            'template_key' => $message->template,
            'contact_id' => $message->contact->id,
            'context_type' => $message->context?->getMorphClass(),
            'context_id' => $message->context?->getKey(),
            'about_type' => $message->subject->getMorphClass(),
            'about_id' => $message->subject->getKey(),
            'sent_by' => $message->sender?->id,
            'is_marketing' => $this->templates->get($message->template)->isMarketing,
        ];

        // Two callers with the same key at once: the second gets the message of the first.
        $stored = $message->idempotencyKey === null
            ? CustomerMessage::query()->create($attributes)
            : CustomerMessage::query()->createOrFirst(['idempotency_key' => $this->keyFor($message->idempotencyKey, $content['channel'])], $attributes);

        if (! $stored->wasRecentlyCreated) {
            return $stored;
        }

        $this->recordOnTimeline($message, $stored, $label);

        if ($stored->status === MessageStatus::Queued) {
            match ($stored->channel) {
                ChannelType::Email => SendCustomerEmail::dispatch($stored->id)->afterCommit(),
                ChannelType::Sms => SendCustomerSms::dispatch($stored->id)->afterCommit(),
            };
        }

        return $stored;
    }

    /**
     * @return array{channel: ChannelType, status: MessageStatus, to_address: string|null, body: string, ...}
     */
    private function content(OutgoingMessage $message, MessageTemplate $text): array
    {
        $template = $this->templates->get($message->template);
        $tracksOpens = $this->settings->get(FollowUpSettings::class)->track_opens;
        $needsLink = $text->channel === ChannelType::Email
            ? $template->isMarketing || $tracksOpens
            : $template->isMarketing && $this->channels->find($text->channel)?->acceptsReplies() === false;
        $linkToken = $needsLink ? Str::random(self::LINK_TOKEN_LENGTH) : null;
        $rendered = $this->renderTemplate->handle($message->template, $text->channel, $text->subject, $text->body, [
            ...$template->recordsFor($message->subject),
            ...$message->records,
            'contact' => $message->contact,
        ], note: $message->note, linkToken: $linkToken, tracksOpens: $tracksOpens);

        $content = [
            'channel' => $text->channel,
            'status' => MessageStatus::Queued,
            'to_address' => $this->reachability->addressFor($message->contact, $text->channel),
            'body' => $rendered->text,
            'link_token' => $linkToken,
        ];

        if ($text->channel !== ChannelType::Email) {
            return $content;
        }

        return [
            ...$content,
            'subject' => mb_substr((string) $rendered->subject, 0, MessageTemplateRules::SUBJECT_MAX),
            'html' => $rendered->html,
            'attachments' => $message->attachments === [] ? null : array_map(fn (MessageAttachment $file): array => ['path' => $file->path, 'name' => $file->name], $message->attachments),
        ];
    }

    /**
     * @return array{channel: ChannelType, status: MessageStatus, body: string, error: string}
     */
    private function skipped(OutgoingMessage $message, bool $isRefused): array
    {
        $channel = $message->text->channel ?? ChannelType::Email;

        return [
            'channel' => $channel,
            'status' => MessageStatus::Skipped,
            'body' => '',
            'error' => match (true) {
                $isRefused => self::unsubscribedReason(),
                $channel === ChannelType::Sms => __('The contact has no phone number that gets SMS.'),
                $this->reachability->hasBounced($message->contact) => __('Emails to this address came back. Check the address on the contact page.'),
                $message->text !== null || $this->routes->hasText($message->template) => __('The contact has no email address.'),
                default => __('The message template is switched off or has no text.'),
            },
        ];
    }

    public static function unsubscribedReason(): string
    {
        return __('The customer unsubscribed from follow-up messages.');
    }

    /**
     * Only a message a person sent counts as contacting the customer (K7).
     */
    private function recordOnTimeline(OutgoingMessage $message, CustomerMessage $stored, string $label): void
    {
        $isSkipped = $stored->status === MessageStatus::Skipped;
        $isEmail = $stored->channel === ChannelType::Email;

        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: match (true) {
                $isSkipped => $isEmail ? self::EMAIL_NOT_SENT : self::SMS_NOT_SENT,
                $isEmail => self::EMAIL_SENT,
                default => self::SMS_SENT,
            },
            subject: $stored,
            summary: match (true) {
                $isSkipped => __(':message not sent. :reason', ['message' => $label, 'reason' => $stored->error]),
                $isEmail => __('Email sent: :subject', ['subject' => $stored->subject]),
                default => __('SMS sent: :message', ['message' => $label]),
            },
            context: $message->context,
            contactId: $stored->contact_id,
            actor: $message->sender,
            properties: ['template' => $stored->template_key],
            countsAsContact: ! $isSkipped && $message->sender !== null,
        ));
    }
}
