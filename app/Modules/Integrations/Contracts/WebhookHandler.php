<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use Illuminate\Http\Request;

/**
 * What one provider does with its webhooks (DES-0004 "Inbound webhook
 * pipeline"). Named by `ProviderDefinition::$webhookHandler`; the pipeline
 * around it stores, queues, retries and replays.
 *
 * Everything but `process()` runs while the provider waits for an answer, so
 * it must not call other services.
 */
interface WebhookHandler
{
    /**
     * Whether the provider really sent it: the signature over the raw body
     * (`$request->getContent()`), compared with `hash_equals`. Return false
     * when no signing secret is stored.
     *
     * Take the secret from `ActiveConnection::forWebhook()`, which also finds
     * it while the module is switched off: such calls are still verified and
     * then stored as ignored.
     *
     * A provider that can only be asked whether a call is genuine returns
     * true here and asks in `process()`, before anything else.
     */
    public function verify(Request $request): bool;

    /**
     * The provider's id of the event, the same on every delivery of it; for a
     * provider without ids, a hash of the body.
     */
    public function eventId(Request $request): string;

    /**
     * For example `checkout.session.completed`.
     */
    public function eventType(Request $request): ?string;

    /**
     * The connection the event belongs to.
     */
    public function connectionFor(Request $request): ?IntegrationConnection;

    /**
     * Names of the extra headers `process()` needs. They are stored readable,
     * so never name one that carries a secret.
     *
     * @return list<string>
     */
    public function headersToKeep(): array;

    /**
     * Handles a stored call, on the `webhooks` queue: hands the data to the
     * consumer module's Action. It can run more than once for the same call,
     * so that Action must recognise what it already has (by the provider's id
     * of the lead or payment).
     *
     * An exception makes the pipeline try again later.
     */
    public function process(WebhookCall $call): void;
}
