<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\WebhookEvent;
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
     * The events in the request, usually one. A provider that puts several
     * in one delivery gets one each, so each is tried again on its own. Leave
     * out what the CRM has no use for; an empty list stores nothing.
     *
     * @return list<WebhookEvent>
     */
    public function events(Request $request): array;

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
     * An exception makes the pipeline try again later, except `WebhookIgnored`.
     */
    public function process(WebhookCall $call): void;
}
