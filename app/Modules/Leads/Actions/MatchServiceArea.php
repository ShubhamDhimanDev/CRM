<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\ServiceAreaMatch;
use App\Modules\Leads\Models\ServiceArea;
use App\Modules\Leads\Models\ServiceAreaLocation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finds the service area of a place (DES-0007 "Leads", #6): by exact
 * postcode, else by locality; the oldest area wins when two cover it. A
 * place is out of area when the active areas list its kind of detail and
 * none has it, so nothing is flagged without areas, without a place, or
 * for a locality while the areas only list postcodes.
 */
class MatchServiceArea
{
    public function handle(?string $postcode, ?string $locality): ServiceAreaMatch
    {
        $details = array_filter([
            'postcode' => ServiceAreaRules::normalizePostcode((string) $postcode),
            'locality_normalized' => ServiceAreaRules::normalizeLocality((string) $locality),
        ], fn (string $value): bool => $value !== '');

        foreach ($details as $column => $value) {
            $location = $this->locations()->where($column, $value)->orderBy('service_area_id')->first();

            if ($location !== null) {
                return new ServiceAreaMatch($location->service_area_id);
            }
        }

        foreach (array_keys($details) as $column) {
            if ($this->locations()->whereNotNull($column)->exists()) {
                return new ServiceAreaMatch(isOutOfArea: true);
            }
        }

        return new ServiceAreaMatch;
    }

    /**
     * @return Builder<ServiceAreaLocation>
     */
    private function locations(): Builder
    {
        return ServiceAreaLocation::query()->whereIn('service_area_id', ServiceArea::query()->whereNull('archived_at')->select('id'));
    }
}
