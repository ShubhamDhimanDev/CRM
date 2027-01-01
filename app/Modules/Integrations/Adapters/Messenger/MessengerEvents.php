<?php

namespace App\Modules\Integrations\Adapters\Messenger;

use App\Modules\Communications\Actions\ReceiveChatMessage;
use App\Modules\Communications\Actions\RecordChatProgress;
use App\Modules\Communications\Data\ReceivedChatMessage;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Communications\Queries\ChatProfile;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Carbon\CarbonImmutable;

/**
 * What happens in the Messenger chats of the page (#15, DES-0042): messages
 * and buttons of customers, and how far they read. Each becomes an event of
 * its own, so one that is delivered twice is handled once.
 *
 * A Meta app has a single webhook address for everything about a page. When
 * the app also sends leads of ads, messages therefore come to the address of
 * Meta, and both handlers use this class.
 */
class MessengerEvents
{
    /**
     * The entry of a stored call that shows it is one of these.
     */
    private const string PAYLOAD_KEY = 'messaging';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly MessengerMessageReader $reader,
        private readonly MessengerChats $chats,
        private readonly ReceiveChatMessage $receiveChatMessage,
        private readonly RecordChatProgress $recordProgress,
        private readonly ChatProfile $chatProfile,
    ) {}

    /**
     * @return list<WebhookEvent> Only those of the connected page
     */
    public function in(string $content): array
    {
        $body = json_decode($content, associative: true, flags: JSON_BIGINT_AS_STRING);
        $connection = $this->connections->forWebhook(MessengerChats::KEY);
        $events = [];

        if ($connection === null || ! is_array($body) || ($body['object'] ?? null) !== 'page') {
            return [];
        }

        foreach ($this->lists($body['entry'] ?? null) as $entry) {
            foreach ($this->lists($entry['messaging'] ?? null) as $event) {
                $customerId = $event['sender']['id'] ?? null;
                $pageId = $event['recipient']['id'] ?? null;

                if (! is_string($customerId) || ! ctype_digit($customerId) || $pageId !== $connection->setting('page_id')) {
                    continue;
                }

                [$type, $id] = $this->identify($customerId, $event);

                if ($id !== null) {
                    $events[] = new WebhookEvent("messenger:{$type}:{$id}", "messenger_{$type}", $connection, json_encode([self::PAYLOAD_KEY => $event], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
                }
            }
        }

        return $events;
    }

    public function owns(WebhookCall $call): bool
    {
        return is_array($call->json()[self::PAYLOAD_KEY] ?? null);
    }

    public function process(WebhookCall $call): void
    {
        $event = $call->json()[self::PAYLOAD_KEY] ?? [];
        $pageId = (string) ($event['recipient']['id'] ?? '');
        $customerId = (string) ($event['sender']['id'] ?? '');

        if (! $this->connections->isSwitchedOn(MessengerChats::KEY) || $this->connections->forWebhook(MessengerChats::KEY)?->setting('page_id') !== $pageId) {
            throw new WebhookIgnored('This page is not connected to Messenger.');
        }

        $status = match (true) {
            isset($event['read']) => ChatMessageStatus::Read,
            isset($event['delivery']) => ChatMessageStatus::Delivered,
            default => null,
        };

        if ($status !== null) {
            $until = $event['read']['watermark'] ?? $event['delivery']['watermark'] ?? null;

            if (is_numeric($until)) {
                $this->recordProgress->handle(MessengerChats::KEY, $pageId, $customerId, $status, CarbonImmutable::createFromTimestampMsUTC((int) $until));
            }

            return;
        }

        $received = $this->reader->read($pageId, $customerId, $event, $call->received_at);

        if ($received === []) {
            throw new WebhookIgnored('This is not a message of a customer.');
        }

        $name = $this->chatProfile->isNamed(MessengerChats::KEY, $pageId, $customerId) ? null : $this->chats->profileName($customerId);

        foreach ($received as $message) {
            $this->receiveChatMessage->handle($name === null ? $message : $this->withName($message, $name));
        }
    }

    /**
     * @param  array<array-key, mixed>  $event
     * @return array{string, string|null}
     */
    private function identify(string $customerId, array $event): array
    {
        foreach (['delivery', 'read'] as $type) {
            $until = $event[$type]['watermark'] ?? null;

            if (is_numeric($until)) {
                return [$type, "{$customerId}:{$until}"];
            }
        }

        return ['message', MessengerMessageReader::idOf($customerId, $event)];
    }

    private function withName(ReceivedChatMessage $message, string $name): ReceivedChatMessage
    {
        return new ReceivedChatMessage(...[...get_object_vars($message), 'profileName' => $name]);
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function lists(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}
