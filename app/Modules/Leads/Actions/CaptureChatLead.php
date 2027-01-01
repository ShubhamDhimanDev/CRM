<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Communications\Actions\LinkChat;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ChatProviders;
use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Data\Settings\LeadCaptureSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Makes a lead of a chat message (DES-0036 "Leads", #11), when it is a new
 * enquiry.
 *
 * It is not while the contact has an open deal: the chat is filed there. Nor
 * within `leads.capture.chat_quiet_days` after their last deal was closed or
 * their last chat brought in a lead, as a "thank you" is no enquiry; the chat
 * stays with that deal. A click on an ad always is one.
 *
 * Each messaging app has one lead source, made with its first message; an
 * administrator who switches it off gets chats without leads.
 */
class CaptureChatLead
{
    private const int LOCK_SECONDS = 30;

    private const int LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private readonly CaptureLead $captureLead,
        private readonly LinkChat $linkChat,
        private readonly ChatProviders $chatProviders,
        private readonly Settings $settings,
    ) {}

    public function handle(int $messageId): void
    {
        $message = ChatMessage::query()->find($messageId);

        if ($message === null) {
            return;
        }

        // Two first messages a moment apart are one enquiry.
        Cache::lock("leads:chat:{$message->chat_id}", self::LOCK_SECONDS)->block(
            self::LOCK_WAIT_SECONDS,
            fn () => $this->capture($message),
        );
    }

    private function capture(ChatMessage $message): void
    {
        $chat = Chat::query()->with('contact')->find($message->chat_id);

        if ($chat === null || $chat->contact->trashed() || $chat->contact->isErased()) {
            return;
        }

        $open = $this->deals($chat)->where('status', DealStatus::Open)->orderByDesc('id')->first();

        if ($open !== null) {
            if (! $this->isAbout($chat, $this->deals($chat)->where('status', DealStatus::Open))) {
                $this->linkChat->handle($chat, $open, $message);
            }

            return;
        }

        $isFromAd = isset($message->ad['id']) || isset($message->ad['click_id']);

        if (! $isFromAd && $this->isQuiet($chat)) {
            return;
        }

        $source = $this->source($chat->channel);

        if (! $source->acceptsSubmissions()) {
            return;
        }

        $text = $message->text ?? __($message->kind->label());

        $lead = $this->captureLead->handle(new LeadSubmission([
            'source_id' => $source->id,
            'external_id' => 'sha256:'.hash('sha256', (string) $message->provider_message_id),
            'status' => SubmissionStatus::Pending,
            'payload' => ['message' => $text],
            'received_at' => $message->occurred_at,
        ]), new LeadData(
            contactId: $chat->contact_id,
            message: $text,
            attribution: new AttributionData(
                // Messenger names the ad, but no click that tells the channel.
                utmMedium: $isFromAd && ! isset($message->ad['click_id']) ? 'paid_social' : null,
                referrer: $message->ad['url'] ?? null,
                clickIds: ['ctwa_clid' => $message->ad['click_id'] ?? null],
                adId: $message->ad['id'] ?? null,
                adName: $message->ad['headline'] ?? null,
            ),
        ));

        $this->linkChat->handle($chat, $lead->deal, $message, isNewLead: true);
    }

    /**
     * @return Builder<Deal>
     */
    private function deals(Chat $chat): Builder
    {
        return Deal::query()->where('contact_id', $chat->contact_id);
    }

    /**
     * @param  Builder<Deal>  $deals
     */
    private function isAbout(Chat $chat, Builder $deals): bool
    {
        return $chat->context_type === Deal::ALIAS && $deals->whereKey($chat->context_id)->exists();
    }

    /**
     * Whether something with the customer ended only a while ago.
     */
    private function isQuiet(Chat $chat): bool
    {
        $since = now()->subDays($this->settings->get(LeadCaptureSettings::class)->chat_quiet_days);

        return $chat->lead_captured_at?->gte($since) === true
            || $this->deals($chat)->where('closed_at', '>=', $since)->exists();
    }

    private function source(string $channel): LeadSource
    {
        return LeadSource::query()->createOrFirst(['key' => $channel], [
            'name' => $this->chatProviders->label($channel),
            'type' => SourceType::Chat,
            'is_active' => true,
        ]);
    }
}
