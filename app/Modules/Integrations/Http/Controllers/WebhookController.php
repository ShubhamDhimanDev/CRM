<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\Actions\ReceiveWebhook;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The public address providers send their webhooks to (DES-0004 "Inbound
 * webhook pipeline"): no session, no CSRF token; the signature is the proof.
 *
 * It is not behind the module switch: while Integrations is off a genuine
 * call is stored as ignored and still answered with 200, because providers
 * give up on an address that keeps refusing.
 */
class WebhookController extends Controller
{
    /**
     * The largest body accepted, in bytes.
     */
    private const int MAX_BYTES = 1024 * 1024;

    public function store(Request $request, string $provider, ProviderRegistry $providers, ReceiveWebhook $receiveWebhook): JsonResponse
    {
        $handler = $providers->webhookHandlerFor($provider);

        if ($handler === null) {
            return response()->json(['message' => 'Unknown provider.'], 404);
        }

        if ((int) $request->header('Content-Length') > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES) {
            return response()->json(['message' => 'Too large.'], 413);
        }

        if (! $handler->verify($request)) {
            $this->logRejection($provider, $request->ip());

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $receiveWebhook->handle($provider, $handler, $request);

        return response()->json(['received' => true]);
    }

    /**
     * One line per provider and minute, so a flood of forged calls cannot
     * fill the log. Nothing the sender wrote is logged.
     */
    private function logRejection(string $provider, ?string $ip): void
    {
        RateLimiter::attempt("integrations:webhook-rejected:{$provider}", 1, function () use ($provider, $ip): void {
            Log::channel('integrations')->warning('Webhook with an invalid signature rejected.', ['provider' => $provider, 'ip' => $ip]);
        });
    }
}
