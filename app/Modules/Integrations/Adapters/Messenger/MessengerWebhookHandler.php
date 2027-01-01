<?php

namespace App\Modules\Integrations\Adapters\Messenger;

use App\Modules\Integrations\Contracts\AnswersWebhookChallenge;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use Illuminate\Http\Request;

/**
 * The webhook address of a Meta app that is used for Messenger only
 * (DES-0045). What is in a delivery, `MessengerEvents` knows.
 */
class MessengerWebhookHandler implements AnswersWebhookChallenge, WebhookHandler
{
    private const string SIGNATURE_PREFIX = 'sha256=';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly MessengerEvents $events,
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
        return $this->events->in($request->getContent());
    }

    public function headersToKeep(): array
    {
        return [];
    }

    public function process(WebhookCall $call): void
    {
        $this->events->process($call);
    }

    private function secret(string $key): ?string
    {
        return $this->connections->forWebhook(MessengerChats::KEY)?->secrets()->get($key);
    }
}
