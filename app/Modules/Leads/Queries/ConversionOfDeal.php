<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Actions\RegisterAdForm;
use App\Modules\Leads\Data\AdConversion;
use App\Modules\Leads\Enums\AdConversionEvent;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSubmission;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * What an ad platform would be told about a deal (DES-0036, #10), read at the
 * moment it is sent.
 */
class ConversionOfDeal
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Null when the deal did not come in as a lead, came from a form that was
     * not finished, or its contact was erased.
     */
    public function handle(Deal $deal, AdConversionEvent $event, CarbonImmutable $occurredAt): ?AdConversion
    {
        $attribution = LeadAttribution::query()->with('source')->where('deal_id', $deal->id)->first();
        $contact = $deal->contact;

        if ($attribution === null || $attribution->is_incomplete || $attribution->source->type === SourceType::Import || $contact->isErased()) {
            return null;
        }

        $form = $attribution->source->options[RegisterAdForm::OPTION] ?? null;
        $platform = $attribution->source->type === SourceType::AdPlatform && is_array($form) && is_string($form['platform'] ?? null) ? $form['platform'] : null;
        $isPurchase = $event === AdConversionEvent::Purchase;
        $code = (string) $this->settings->get(RegionalSettings::class)->currency;
        $currency = Currency::isKnown($code) ? Currency::of($code) : null;

        return new AdConversion(
            id: "crm-deal-{$deal->id}-{$event->value}",
            event: $event,
            occurredAt: $occurredAt,
            capturedAt: $attribution->captured_at,
            platform: $platform,
            platformLeadId: $platform === null ? null : LeadSubmission::query()
                ->where('deal_id', $deal->id)
                ->where('source_id', $attribution->source_id)
                ->whereNotNull('external_id')
                ->orderBy('id')
                ->first()
                ?->external_id,
            clickIds: $attribution->click_ids ?? [],
            email: $contact->email,
            phone: $contact->phone_e164,
            value: $isPurchase && $currency !== null ? $deal->value?->toDecimalString($currency->minorUnits()) : null,
            currency: $isPurchase ? $currency?->code : null,
        );
    }
}
