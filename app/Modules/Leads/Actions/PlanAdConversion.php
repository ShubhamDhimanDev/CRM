<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\Settings\ConversionSettings;
use App\Modules\Leads\Enums\AdConversionEvent;
use App\Modules\Leads\Enums\AdConversionStatus;
use App\Modules\Leads\Jobs\SendAdConversion;
use App\Modules\Leads\Models\AdConversionRecord;
use App\Modules\Leads\Queries\ConversionOfDeal;
use App\Modules\Leads\Queries\ConversionPlatforms;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Queues an event for the ad platform whose ad brought in a deal (DES-0036,
 * #10): only while an administrator has switched that on, only for such
 * deals, and each event once per deal.
 */
class PlanAdConversion
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ConversionPlatforms $platforms,
        private readonly ConversionOfDeal $conversionOfDeal,
    ) {}

    public function handle(Deal $deal, AdConversionEvent $event, CarbonImmutable $occurredAt): void
    {
        if (! $this->settings->get(ConversionSettings::class)->enabled) {
            return;
        }

        $platforms = $this->platforms->available();
        $conversion = $platforms === [] ? null : $this->conversionOfDeal->handle($deal, $event, $occurredAt);

        if ($conversion === null) {
            return;
        }

        foreach ($platforms as $platform) {
            if (! $platform->accepts($conversion)) {
                continue;
            }

            $record = AdConversionRecord::query()->createOrFirst([
                'deal_id' => $deal->id,
                'platform' => $platform->key(),
                'event' => $event,
            ], [
                'status' => AdConversionStatus::Queued,
                'occurred_at' => $occurredAt,
            ]);

            if ($record->wasRecentlyCreated) {
                SendAdConversion::dispatch($record->id);
            }
        }
    }
}
