<?php

namespace App\Modules\Integrations\Adapters\Messenger;

use App\Modules\Communications\Data\ReceivedChatMessage;
use App\Modules\Communications\Enums\ChatMessageKind;
use Carbon\CarbonImmutable;

/**
 * Turns a message as Messenger sends it into the CRM's own words. Nothing in
 * it is trusted to be there. A message with several files becomes one for each,
 * as the CRM keeps one file with a message.
 */
class MessengerMessageReader
{
    private const int TEXT_MAX = 20000;

    private const int FILES_MAX = 30;

    /**
     * @param  array<array-key, mixed>  $event
     * @return list<ReceivedChatMessage> None when nobody wrote anything
     */
    public function read(string $pageId, string $customerId, array $event, CarbonImmutable $receivedAt): array
    {
        $isButton = is_array($event['postback'] ?? null);
        $message = $isButton ? $event['postback'] : (is_array($event['message'] ?? null) ? $event['message'] : []);
        $id = self::idOf($customerId, $event);

        if ($id === null) {
            return [];
        }

        $text = $this->text($message[$isButton ? 'title' : 'text'] ?? null, self::TEXT_MAX);
        $attachments = is_array($message['attachments'] ?? null) ? array_values(array_filter($message['attachments'], is_array(...))) : [];
        $parts = [];

        foreach (array_slice($attachments, 0, self::FILES_MAX) as $attachment) {
            $part = $this->attachment($attachment);

            // The preview of a link that is in the text already.
            if ($part['kind'] !== ChatMessageKind::Text || ($part['text'] !== null && $text === null)) {
                $parts[] = $part;
            }
        }

        if ($parts === []) {
            $parts[] = ['kind' => $text === null ? ChatMessageKind::Other : ChatMessageKind::Text, 'text' => null, 'file' => null];
        }

        $received = [];

        foreach ($parts as $index => $part) {
            $received[] = new ReceivedChatMessage(
                channel: MessengerChats::KEY,
                accountId: $pageId,
                id: $index === 0 ? $id : "{$id}#".($index + 1),
                kind: $part['kind'],
                sentAt: $this->sentAt($event['timestamp'] ?? null, $receivedAt),
                customerId: $customerId,
                text: $index === 0 ? $text ?? $part['text'] : $part['text'],
                file: $part['file'],
                ad: $index === 0 ? $this->ad($message['referral'] ?? null) : [],
            );
        }

        return $received;
    }

    /**
     * Meta's id of the message; for a button without one, the moment it was
     * pressed. Null for an event that is no message of a customer.
     *
     * @param  array<array-key, mixed>  $event
     */
    public static function idOf(string $customerId, array $event): ?string
    {
        $message = is_array($event['message'] ?? null) ? $event['message'] : null;
        $button = is_array($event['postback'] ?? null) ? $event['postback'] : null;

        // An echo is what the page itself wrote.
        if (($message === null && $button === null) || ($message['is_echo'] ?? false) === true) {
            return null;
        }

        $id = $message['mid'] ?? $button['mid'] ?? null;
        $timestamp = $event['timestamp'] ?? null;

        return match (true) {
            is_string($id) && $id !== '' => strlen($id) > 240 ? 'sha256:'.hash('sha256', $id) : $id,
            $button !== null && is_numeric($timestamp) => "button:{$customerId}:{$timestamp}",
            default => null,
        };
    }

    /**
     * Never in the future, so that a wrong clock does not keep a chat on top.
     */
    private function sentAt(mixed $timestamp, CarbonImmutable $receivedAt): CarbonImmutable
    {
        $sentAt = is_numeric($timestamp) && (int) $timestamp > 0 ? CarbonImmutable::createFromTimestampMsUTC((int) $timestamp) : $receivedAt;

        return $sentAt->min($receivedAt)->startOfSecond();
    }

    /**
     * @param  array<array-key, mixed>  $attachment
     * @return array{kind: ChatMessageKind, text: string|null, file: array{id: string, name: null, type: string}|null}
     */
    private function attachment(array $attachment): array
    {
        $payload = is_array($attachment['payload'] ?? null) ? $attachment['payload'] : [];
        $url = $this->text($payload['url'] ?? null, 4000);
        $kind = match ($attachment['type'] ?? null) {
            'image' => isset($payload['sticker_id']) ? ChatMessageKind::Sticker : ChatMessageKind::Image,
            'video' => ChatMessageKind::Video,
            'audio' => ChatMessageKind::Audio,
            'file' => ChatMessageKind::Document,
            'sticker' => ChatMessageKind::Sticker,
            // Something on Facebook or the web that the customer shared.
            'fallback', 'post', 'reel', 'ig_post', 'ig_reel' => ChatMessageKind::Text,
            default => ChatMessageKind::Other,
        };

        if ($kind === ChatMessageKind::Text) {
            $shared = implode("\n", array_filter([$this->text($payload['title'] ?? $attachment['title'] ?? null, 500), $url]));

            return ['kind' => $shared === '' ? ChatMessageKind::Other : $kind, 'text' => $shared === '' ? null : $shared, 'file' => null];
        }

        return [
            'kind' => $kind,
            'text' => null,
            'file' => $kind === ChatMessageKind::Other || $url === null || ! MessengerChats::isOfMeta($url)
                ? null
                : ['id' => $url, 'name' => null, 'type' => 'application/octet-stream'],
        ];
    }

    /**
     * The ad the chat was opened from ("click to Messenger").
     *
     * @return array<string, string>
     */
    private function ad(mixed $referral): array
    {
        if (! is_array($referral) || ($referral['source'] ?? null) !== 'ADS') {
            return [];
        }

        $adId = $referral['ad_id'] ?? null;

        return array_filter([
            'id' => $this->text(is_int($adId) ? (string) $adId : $adId, 100),
            'headline' => $this->text($referral['ads_context_data']['ad_title'] ?? null, 255),
        ]);
    }

    private function text(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(mb_scrub($value), 0, $max) : null;
    }
}
