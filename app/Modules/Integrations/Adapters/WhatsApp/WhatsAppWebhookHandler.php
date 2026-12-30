<?php

namespace App\Modules\Integrations\Adapters\WhatsApp;

use App\Modules\Communications\Actions\ReceiveChatMessage;
use App\Modules\Communications\Actions\RecordChatMessageStatus;
use App\Modules\Communications\Enums\ChatMessageStatus;
use App\Modules\Integrations\Contracts\AnswersWebhookChallenge;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Http\Request;

/**
 * What WhatsApp sends (#11, DES-0036): messages of customers, and what became
 * of the CRM's own. One delivery can hold several; each becomes an event of
 * its own, known by the id of the message, so one that is delivered twice is
 * stored once. Other changes, and those of another number, are not kept.
 */
class WhatsAppWebhookHandler implements AnswersWebhookChallenge, WebhookHandler
{
    private const string SIGNATURE_PREFIX = 'sha256=';

    private const string MESSAGE = 'message';

    private const string STATUS = 'status';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly WhatsAppMessageReader $reader,
        private readonly ReceiveChatMessage $receiveChatMessage,
        private readonly RecordChatMessageStatus $recordStatus,
    ) {}

    /**
     * Meta asks once, when the address is entered in the app.
     */
    public function challenge(Request $request): ?string
    {
        // PHP turns the dots of `hub.mode` into underscores.
        $given = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');
        $expected = $this->secret('webhook_verify_token');

        return $request->query('hub_mode') === 'subscribe' && $expected !== null && is_string($given) && hash_equals($expected, $given) && is_string($challenge)
            ? $challenge
            : null;
    }

    public function verify(Request $request): bool
    {
        $secret = $this->secret('app_secret');
        $signature = $request->header('X-Hub-Signature-256');

        return $secret !== null
            && is_string($signature)
            && hash_equals(self::SIGNATURE_PREFIX.hash_hmac('sha256', $request->getContent(), $secret), $signature);
    }

    public function events(Request $request): array
    {
        $connection = $this->connections->forWebhook(WhatsAppChats::KEY);
        $body = json_decode($request->getContent(), associative: true, flags: JSON_BIGINT_AS_STRING);
        $events = [];

        if (! is_array($body) || ($body['object'] ?? null) !== 'whatsapp_business_account') {
            return [];
        }

        foreach ($this->lists($body['entry'] ?? null) as $entry) {
            foreach ($this->lists($entry['changes'] ?? null) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $numberId = $value['metadata']['phone_number_id'] ?? null;

                if (($change['field'] ?? null) !== 'messages' || ! is_string($numberId) || $numberId !== $connection?->setting('phone_number_id')) {
                    continue;
                }

                foreach ($this->lists($value['messages'] ?? null) as $message) {
                    $events[] = $this->event(self::MESSAGE, $message, '', $numberId, $connection, ['contact' => $this->contactOf($message, $this->lists($value['contacts'] ?? null))]);
                }

                foreach ($this->lists($value['statuses'] ?? null) as $status) {
                    $events[] = $this->event(self::STATUS, $status, ':'.(is_string($status['status'] ?? null) ? $status['status'] : ''), $numberId, $connection);
                }
            }
        }

        return array_values(array_filter($events));
    }

    public function headersToKeep(): array
    {
        return [];
    }

    public function process(WebhookCall $call): void
    {
        $event = $call->json();
        $numberId = is_string($event['phone_number_id'] ?? null) ? $event['phone_number_id'] : '';

        if ($this->connections->forWebhook(WhatsAppChats::KEY)?->setting('phone_number_id') !== $numberId) {
            throw new WebhookIgnored('This WhatsApp number is not connected.');
        }

        if (is_array($event[self::MESSAGE] ?? null)) {
            $received = $this->reader->read($numberId, $event[self::MESSAGE], is_array($event['contact'] ?? null) ? $event['contact'] : [], $call->received_at);

            if ($received === null) {
                throw new WebhookIgnored('This message does not say who sent it.');
            }

            $this->receiveChatMessage->handle($received);
        } else {
            $this->recordStatus($numberId, is_array($event[self::STATUS] ?? null) ? $event[self::STATUS] : []);
        }
    }

    /**
     * @param  array<array-key, mixed>  $given
     */
    private function recordStatus(string $numberId, array $given): void
    {
        $status = match ($given['status'] ?? null) {
            'sent' => ChatMessageStatus::Sent,
            'delivered' => ChatMessageStatus::Delivered,
            // A voice message that was listened to.
            'read', 'played' => ChatMessageStatus::Read,
            'failed' => ChatMessageStatus::Failed,
            default => null,
        };
        $code = $given['errors'][0]['code'] ?? null;
        $reference = $given['biz_opaque_callback_data'] ?? null;

        $isKnown = $status !== null && $this->recordStatus->handle(
            WhatsAppChats::KEY,
            $numberId,
            is_string($given['id'] ?? null) ? $given['id'] : '',
            is_string($reference) ? $reference : null,
            $status,
            $status === ChatMessageStatus::Failed ? WhatsAppErrors::message(is_int($code) || is_string($code) ? (string) $code : null) : null,
        );

        if (! $isKnown) {
            throw new WebhookIgnored('This report is not about a message of the CRM.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @param  array<string, mixed>  $more
     */
    private function event(string $type, array $item, string $suffix, string $numberId, mixed $connection, array $more = []): ?WebhookEvent
    {
        $id = $item['id'] ?? null;

        return ! is_string($id) || $id === '' ? null : new WebhookEvent(
            id: "{$type}:{$id}{$suffix}",
            type: $type,
            connection: $connection,
            payload: json_encode(['phone_number_id' => $numberId, $type => $item, ...$more], JSON_THROW_ON_ERROR),
        );
    }

    /**
     * What WhatsApp says about the sender of a message. A delivery with
     * several contacts names each by the ids in its message.
     *
     * @param  array<array-key, mixed>  $message
     * @param  list<array<array-key, mixed>>  $contacts
     * @return array<array-key, mixed>|null
     */
    private function contactOf(array $message, array $contacts): ?array
    {
        foreach ($contacts as $contact) {
            foreach (['user_id' => 'from_user_id', 'wa_id' => 'from'] as $inContact => $inMessage) {
                if (isset($contact[$inContact], $message[$inMessage]) && $contact[$inContact] === $message[$inMessage]) {
                    return $contact;
                }
            }
        }

        return null;
    }

    /**
     * @return list<array<array-key, mixed>>
     */
    private function lists(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    private function secret(string $key): ?string
    {
        return $this->connections->forWebhook(WhatsAppChats::KEY)?->secrets()->get($key);
    }
}
