<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\AttributionData;
use App\Modules\Leads\Data\LeadData;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;

/**
 * Stores how a new deal first arrived (DES-0007 "Leads", #5, #6, #9), once
 * per deal: later enquiries added to the deal do not change it. The place
 * is the one the lead names for the service, else its address, else the
 * contact's. `CaptureLead` calls it in its transaction.
 */
class RecordAttribution
{
    public function __construct(
        private readonly DeriveChannel $deriveChannel,
        private readonly MatchServiceArea $matchServiceArea,
    ) {}

    public function handle(Deal $deal, LeadSource $source, LeadData $lead, CarbonImmutable $capturedAt, bool $isIncomplete = false): LeadAttribution
    {
        [$postcode, $locality] = $this->place($deal, $lead);
        $area = $this->matchServiceArea->handle($postcode, $locality);

        return LeadAttribution::query()->create([
            ...$lead->attribution->attributes(),
            'deal_id' => $deal->id,
            'source_id' => $source->id,
            'channel' => $this->deriveChannel->handle($source, $lead->attribution),
            'postcode' => $postcode,
            'locality' => $locality,
            'service_area_id' => $area->serviceAreaId,
            'out_of_area' => $area->isOutOfArea,
            'is_incomplete' => $isIncomplete,
            'captured_at' => $capturedAt,
        ]);
    }

    /**
     * The postcode and locality of the first that has either, so they
     * always belong together.
     *
     * @return array{string|null, string|null}
     */
    private function place(Deal $deal, LeadData $lead): array
    {
        $places = [
            [$lead->attribution->postcode, $lead->attribution->locality],
            [$lead->contact->postcode, $lead->contact->locality],
            [$deal->contact->postcode, $deal->contact->locality],
        ];

        foreach ($places as [$postcode, $locality]) {
            $postcode = AttributionData::tidy($postcode, AttributionData::POSTCODE_MAX);
            $locality = AttributionData::tidy($locality, AttributionData::ID_MAX);

            if ($postcode !== null || $locality !== null) {
                return [$postcode, $locality];
            }
        }

        return [null, null];
    }
}
