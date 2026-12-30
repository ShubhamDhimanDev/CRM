<?php

namespace App\Modules\Integrations\Adapters\WhatsApp;

use App\Modules\Communications\Data\ReceivedChatMessage;
use App\Modules\Communications\Enums\ChatMessageKind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Turns a message as WhatsApp sends it into the CRM's own words. Nothing in
 * it is trusted to be there: a kind the CRM does not know is stored as one it
 * cannot show, so that staff look at the phone.
 */
class WhatsAppMessageReader
{
    private const int TEXT_MAX = 20000;

    private const int NAME_MAX = 150;

    /**
     * @param  array<array-key, mixed>  $message
     * @param  array<array-key, mixed>  $contact
     * @return ReceivedChatMessage|null Null when it does not say who sent it
     */
    public function read(string $numberId, array $message, array $contact, CarbonImmutable $receivedAt): ?ReceivedChatMessage
    {
        $customerId = $this->text($message['from_user_id'] ?? $contact['user_id'] ?? null, 191);
        $phone = $this->phone($message['from'] ?? $contact['wa_id'] ?? null);
        $type = is_string($message['type'] ?? null) ? $message['type'] : '';
        $content = is_array($message[$type] ?? null) ? $message[$type] : [];

        if ($customerId === null && $phone === null) {
            return null;
        }

        $kind = match ($type) {
            'text', 'button', 'interactive' => ChatMessageKind::Text,
            'image' => ChatMessageKind::Image,
            'video' => ChatMessageKind::Video,
            'audio' => ChatMessageKind::Audio,
            'document' => ChatMessageKind::Document,
            'sticker' => ChatMessageKind::Sticker,
            'location' => ChatMessageKind::Location,
            'contacts' => ChatMessageKind::Contact,
            'reaction' => ChatMessageKind::Reaction,
            'system' => ChatMessageKind::Notice,
            default => ChatMessageKind::Other,
        };

        $text = match ($type) {
            'text' => $content['body'] ?? null,
            'button' => $content['text'] ?? null,
            'interactive' => $content['button_reply']['title'] ?? $content['list_reply']['title'] ?? null,
            'image', 'video', 'document' => $content['caption'] ?? null,
            'reaction' => $content['emoji'] ?? null,
            'system' => $content['body'] ?? null,
            'location' => $this->location($content),
            'contacts' => $this->contacts($content),
            default => null,
        };

        return new ReceivedChatMessage(
            channel: WhatsAppChats::KEY,
            accountId: $numberId,
            id: (string) $this->text($message['id'] ?? null, 255),
            kind: $kind,
            sentAt: $this->sentAt($message['timestamp'] ?? null, $receivedAt),
            customerId: $customerId,
            phone: $phone,
            profileName: $this->text($contact['profile']['name'] ?? null, 255),
            text: $this->text($text, self::TEXT_MAX),
            file: $this->file($type, $content),
            ad: $this->ad($message['referral'] ?? null),
            newCustomerId: $type === 'system' ? $this->text($content['user_id'] ?? null, 191) : null,
            newPhone: $type === 'system' ? $this->phone($content['wa_id'] ?? null) : null,
        );
    }

    /**
     * Never in the future, so that a wrong clock does not keep a chat on top.
     */
    private function sentAt(mixed $timestamp, CarbonImmutable $receivedAt): CarbonImmutable
    {
        $sentAt = is_numeric($timestamp) && (int) $timestamp > 0 ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : $receivedAt;

        return $sentAt->min($receivedAt)->startOfSecond();
    }

    /**
     * WhatsApp gives numbers in international form without the plus sign.
     */
    private function phone(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[1-9]\d{5,14}$/D', $value) === 1 ? '+'.$value : null;
    }

    /**
     * @param  array<array-key, mixed>  $content
     * @return array{id: string, name: string|null, type: string}|null
     */
    private function file(string $type, array $content): ?array
    {
        $id = $content['id'] ?? null;

        if (! in_array($type, ['image', 'video', 'audio', 'document', 'sticker'], true) || ! is_string($id) || preg_match('/^\w{1,100}$/D', $id) !== 1) {
            return null;
        }

        $name = $this->text($content['filename'] ?? null, 1000);
        $mimeType = is_string($content['mime_type'] ?? null) ? strtolower(trim(explode(';', $content['mime_type'])[0])) : '';

        return [
            'id' => $id,
            'name' => $name === null ? null : $this->fileName($name),
            'type' => preg_match('~^[a-z]+/[a-z0-9.+-]{1,100}$~D', $mimeType) === 1 ? $mimeType : 'application/octet-stream',
        ];
    }

    /**
     * Without folders and signs that mean something to a computer.
     */
    private function fileName(string $name): ?string
    {
        $name = Str::squish((string) preg_replace('~[\p{C}/\\\\:*?"<>|%]+~u', ' ', $name));

        return $name === '' ? null : mb_substr($name, -self::NAME_MAX);
    }

    /**
     * The ad the chat was opened from ("click to WhatsApp").
     *
     * @return array<string, string>
     */
    private function ad(mixed $referral): array
    {
        if (! is_array($referral)) {
            return [];
        }

        return array_filter([
            'id' => ($referral['source_type'] ?? null) === 'ad' ? $this->text($referral['source_id'] ?? null, 100) : null,
            'click_id' => $this->text($referral['ctwa_clid'] ?? null, 255),
            'headline' => $this->text($referral['headline'] ?? null, 255),
            'url' => $this->text($referral['source_url'] ?? null, 2000),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $content
     */
    private function location(array $content): string
    {
        $latitude = $content['latitude'] ?? null;
        $longitude = $content['longitude'] ?? null;

        return implode("\n", array_filter([
            $this->text($content['name'] ?? null, 255),
            $this->text($content['address'] ?? null, 500),
            is_numeric($latitude) && is_numeric($longitude) ? 'https://www.google.com/maps?q='.(float) $latitude.','.(float) $longitude : null,
        ]));
    }

    /**
     * The name and numbers on each card.
     *
     * @param  array<array-key, mixed>  $content
     */
    private function contacts(array $content): string
    {
        $lines = [];

        foreach (array_slice($content, 0, 20) as $card) {
            $phones = [];

            foreach (is_array($card['phones'] ?? null) ? $card['phones'] : [] as $phone) {
                $phones[] = $this->text($phone['phone'] ?? null, 50);
            }

            $lines[] = implode(', ', array_filter([$this->text($card['name']['formatted_name'] ?? null, 255), ...$phones]));
        }

        return implode("\n", array_filter($lines));
    }

    private function text(mixed $value, int $max): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(mb_scrub($value), 0, $max) : null;
    }
}
