<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;

/**
 * How a deal arrived, for the "Attribution" panel of its page (DES-0007
 * "Leads"). The caller checks that the user may view the deal.
 */
class AttributionForDeal
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Null for a deal without attribution. Of the click ids only the names,
     * because the values mean nothing to people.
     *
     * @return array{source: string, channel: string, utmSource: string|null, utmMedium: string|null, utmCampaign: string|null, utmTerm: string|null, utmContent: string|null, campaign: string|null, adset: string|null, ad: string|null, form: string|null, clickIds: list<string>, referrer: string|null, landingPage: string|null, postcode: string|null, locality: string|null, serviceArea: string|null, isOutOfArea: bool, isIncomplete: bool, capturedAt: string}|null
     */
    public function handle(Deal $deal): ?array
    {
        $attribution = LeadAttribution::query()
            ->with(['source:id,name', 'serviceArea:id,name'])
            ->where('deal_id', $deal->id)
            ->first();

        if ($attribution === null) {
            return null;
        }

        return [
            'source' => $attribution->source->name,
            'channel' => $this->settings->get(LeadChannelsSettings::class)->label($attribution->channel),
            'utmSource' => $attribution->utm_source,
            'utmMedium' => $attribution->utm_medium,
            'utmCampaign' => $attribution->utm_campaign,
            'utmTerm' => $attribution->utm_term,
            'utmContent' => $attribution->utm_content,
            'campaign' => $attribution->campaign_name ?? $attribution->campaign_id,
            'adset' => $attribution->adset_name ?? $attribution->adset_id,
            'ad' => $attribution->ad_name ?? $attribution->ad_id,
            'form' => $attribution->form_name ?? $attribution->form_external_id,
            'clickIds' => array_keys($attribution->click_ids ?? []),
            'referrer' => $attribution->referrer,
            'landingPage' => $attribution->landing_page,
            'postcode' => $attribution->postcode,
            'locality' => $attribution->locality,
            'serviceArea' => $attribution->serviceArea?->name,
            'isOutOfArea' => $attribution->out_of_area,
            'isIncomplete' => $attribution->is_incomplete,
            'capturedAt' => $attribution->captured_at->toIso8601String(),
        ];
    }
}
