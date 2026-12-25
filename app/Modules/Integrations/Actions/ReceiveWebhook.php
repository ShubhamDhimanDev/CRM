<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Jobs\ProcessWebhookCall;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Http\Request;

/**
 * Stores the events of a verified webhook and queues their processing (DES-0004 "Inbound
 * webhook pipeline", steps 4 to 6). The caller has verified the signature.
 *
 * The unique `(provider, event_id)` lets a repeated delivery find the first
 * one instead of adding a second. It is not queued again, unless the first is
 * still waiting: then its job may never have reached the queue, and queueing
 * it twice is harmless (`ProcessWebhookCall` is unique).
 *
 * While Integrations or the module the provider serves is switched off, the
 * call is stored as `ignored` (I6): the provider gets its 200 and keeps the
 * address, and the call can be replayed.
 */
class ReceiveWebhook
{
    public function __construct(private readonly ActiveConnection $connections) {}

    /**
     * @return list<WebhookCall> One per event
     */
    public function handle(string $provider, WebhookHandler $handler, Request $request): array
    {
        $status = $this->connections->isSwitchedOn($provider) ? WebhookStatus::Received : WebhookStatus::Ignored;
        $headers = $this->headers($handler, $request);
        $calls = [];

        foreach ($handler->events($request) as $event) {
            $payload = $event->payload ?? $request->getContent();
            $calls[] = $call = WebhookCall::query()->createOrFirst([
                'provider' => $provider,
                'event_id' => $this->eventId($event->id, $payload),
            ], [
                'event_type' => $event->type === null ? null : mb_substr($event->type, 0, WebhookCall::MAX_EVENT_TYPE_LENGTH),
                'connection_id' => $event->connection?->id,
                'payload' => $payload,
                'headers' => $headers,
                'status' => $status,
                'attempts' => 0,
                'received_at' => now(),
            ]);

            if ($call->status === WebhookStatus::Received) {
                ProcessWebhookCall::dispatch($call->id);
            }
        }

        return $calls;
    }

    /**
     * The provider's event id; hashed when it does not fit the column, and
     * the hash of the payload when the provider sent none.
     */
    private function eventId(string $eventId, string $payload): string
    {
        return match (true) {
            $eventId === '' => 'sha256:'.hash('sha256', $payload),
            mb_strlen($eventId) > WebhookCall::MAX_EVENT_ID_LENGTH => 'sha256:'.hash('sha256', $eventId),
            default => $eventId,
        };
    }

    /**
     * @return array<string, string>
     */
    private function headers(WebhookHandler $handler, Request $request): array
    {
        $headers = [];

        foreach (['content-type', ...$handler->headersToKeep()] as $name) {
            $value = $request->header($name);

            if (is_string($value)) {
                $headers[mb_strtolower($name)] = $value;
            }
        }

        return $headers;
    }
}
