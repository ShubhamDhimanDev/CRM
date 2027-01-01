<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Adapters\Messenger\MessengerEvents;
use App\Modules\Integrations\Contracts\AnswersWebhookChallenge;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use App\Modules\Leads\Actions\ReceiveAdLead;
use Illuminate\Http\Request;

/**
 * Meta's webhooks (#8). One delivery can hold several leads, up to 1,000
 * changes; each lead becomes an event of its own, known by its lead id, so
 * a lead that is delivered twice is stored once. Messages to the page come to
 * the same address when the app is also used for Messenger (DES-0042). Other
 * changes are not kept.
 *
 * A delivery names a lead by id only; its answers are fetched when the event
 * is processed, and tried again while Meta does not give them.
 */
class MetaWebhookHandler implements AnswersWebhookChallenge, WebhookHandler
{
    private const string SIGNATURE_PREFIX = 'sha256=';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly ProviderApp $apps,
        private readonly MetaLeadSource $leadSource,
        private readonly ReceiveAdLead $receiveAdLead,
        private readonly MessengerEvents $messengerEvents,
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

        if ($request->query('hub_mode') !== 'subscribe'
            || $expected === null
            || ! is_string($given)
            || ! hash_equals($expected, $given)
            || ! is_string($challenge)) {
            return null;
        }

        return $challenge;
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
        $body = json_decode($request->getContent(), associative: true, flags: JSON_BIGINT_AS_STRING);
        $connection = $this->connections->forWebhook(MetaGraph::KEY);
        $events = [];

        foreach ($this->leads($body) as $lead) {
            $events[] = new WebhookEvent(
                id: MetaOAuth::LEADS.":{$lead['leadgen_id']}",
                type: MetaOAuth::LEADS,
                connection: $connection?->external_account_id === $lead['page_id'] ? $connection : null,
                payload: json_encode($lead, JSON_THROW_ON_ERROR),
            );
        }

        return [...$events, ...$this->messengerEvents->in($request->getContent())];
    }

    public function headersToKeep(): array
    {
        return [];
    }

    public function process(WebhookCall $call): void
    {
        if ($this->messengerEvents->owns($call)) {
            $this->messengerEvents->process($call);

            return;
        }

        $event = $call->json();
        $pageId = $event['page_id'] ?? null;
        $leadId = $event['leadgen_id'] ?? null;

        if ($this->connections->forWebhook(MetaGraph::KEY)?->external_account_id !== $pageId) {
            throw new WebhookIgnored('The page of this lead is not connected.');
        }

        $this->receiveAdLead->handle($this->leadSource, $this->leadSource->fetchLead(is_string($leadId) ? $leadId : ''), $call->received_at);
    }

    /**
     * The new leads in a delivery: ids only, the answers are not in it.
     *
     * @return list<array<string, string>>
     */
    private function leads(mixed $body): array
    {
        $leads = [];

        if (! is_array($body) || ($body['object'] ?? null) !== 'page') {
            return [];
        }

        foreach ($this->lists($body['entry'] ?? null) as $entry) {
            foreach ($this->lists($entry['changes'] ?? null) as $change) {
                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $value['page_id'] ??= $entry['id'] ?? null;
                $lead = array_map(strval(...), array_filter(
                    array_intersect_key($value, array_flip(['leadgen_id', 'page_id', 'form_id', 'ad_id', 'adgroup_id', 'created_time'])),
                    fn (mixed $id): bool => is_string($id) || is_int($id),
                ));

                if (($change['field'] ?? null) === MetaOAuth::LEADS && isset($lead['leadgen_id'], $lead['page_id'])) {
                    $leads[] = $lead;
                }
            }
        }

        return $leads;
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
        $app = $this->apps->for(MetaGraph::KEY);

        return $app instanceof IntegrationApp ? $app->secrets()->get($key) : null;
    }
}
