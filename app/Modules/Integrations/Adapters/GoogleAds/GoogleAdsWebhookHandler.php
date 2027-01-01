<?php

namespace App\Modules\Integrations\Adapters\GoogleAds;

use App\Modules\Integrations\Contracts\AnswersWebhook;
use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Leads\Actions\ReceiveAdLead;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The leads Google Ads sends (#15, DES-0042), one in each delivery. Google
 * does not sign them: the key the administrator entered at Google is in the
 * body. It is taken out before the lead is stored.
 *
 * A test only makes the form known, so that its answers can be mapped.
 */
class GoogleAdsWebhookHandler implements AnswersWebhook, WebhookHandler
{
    private const string LEAD = 'lead';

    private const string TEST = 'test';

    /**
     * The form id in the test of a form that was not saved yet.
     */
    private const string UNSAVED_FORM = '123456789';

    /**
     * What is stored of a delivery.
     */
    private const array KEPT = ['lead_id', 'form_id', 'campaign_id', 'adgroup_id', 'asset_group_id', 'creative_id', 'gcl_id', 'is_test', 'user_column_data'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly GoogleAdsLeadForms $leadForms,
        private readonly ReceiveAdLead $receiveAdLead,
    ) {}

    public function verify(Request $request): bool
    {
        $expected = $this->connections->forWebhook(GoogleAdsLeadForms::KEY)?->secrets()->get('webhook_key');
        $body = $this->body($request->getContent());
        // Google's own samples write it both ways.
        $given = $body['google_key'] ?? $body['Google_key'] ?? null;

        return $expected !== null && $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    public function events(Request $request): array
    {
        $body = array_intersect_key($this->body($request->getContent()), array_flip(self::KEPT));
        $lead = $this->leadForms->read($body);

        if ($lead === null) {
            return [];
        }

        $isTest = ($body['is_test'] ?? false) === true;

        return [new WebhookEvent(
            // Tests may all name the same lead.
            id: $isTest ? '' : self::LEAD.":{$lead->id}",
            type: $isTest ? self::TEST : self::LEAD,
            connection: $this->connections->forWebhook(GoogleAdsLeadForms::KEY),
            payload: json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        )];
    }

    public function headersToKeep(): array
    {
        return [];
    }

    /**
     * Google asks for an empty object.
     */
    public function answer(Request $request): Response
    {
        return new Response('{}', headers: ['Content-Type' => 'application/json']);
    }

    public function process(WebhookCall $call): void
    {
        $given = $call->json();
        $lead = $this->leadForms->read($given) ?? throw new WebhookIgnored('This is not a lead.');

        if (($given['is_test'] ?? false) !== true) {
            $this->receiveAdLead->handle($this->leadForms, $lead, $call->received_at);

            return;
        }

        if ($lead->formId === self::UNSAVED_FORM) {
            throw new WebhookIgnored('A test of a form that is not saved at Google yet.');
        }

        $this->receiveAdLead->source($this->leadForms, $lead);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(string $content): array
    {
        $body = json_decode($content, associative: true, flags: JSON_BIGINT_AS_STRING);

        return is_array($body) ? $body : [];
    }
}
