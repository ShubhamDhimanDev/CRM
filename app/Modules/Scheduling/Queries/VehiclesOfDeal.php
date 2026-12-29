<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Scheduling\Data\ServicedVehicle;
use App\Modules\Scheduling\Data\Settings\ServiceRemindersSettings;
use Illuminate\Support\Str;

/**
 * What the jobs of a deal are done on (DES-0028): the assets chosen on the
 * deal, else what its custom fields say. A registration that belongs to the
 * customer's company is that asset.
 */
class VehiclesOfDeal
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @return non-empty-list<ServicedVehicle>
     */
    public function handle(Deal $deal): array
    {
        $assets = array_values($deal->assets->map(fn (CompanyAsset $asset): ServicedVehicle => new ServicedVehicle($asset))->all());

        if ($assets !== []) {
            return $assets;
        }

        $field = $this->settings->get(ServiceRemindersSettings::class)->vehicle_field;
        $value = $field === null ? null : ($deal->customFields()[$field] ?? null);
        $identifier = is_scalar($value) ? trim((string) $value) : '';
        $asset = $identifier === '' ? null : Company::ofContact($deal->contact_id)?->assets()->whereNull('archived_at')
            ->get()
            ->first(fn (CompanyAsset $asset): bool => ServicedVehicle::keyOf($asset->identifier) === ServicedVehicle::keyOf($identifier));

        if ($asset !== null) {
            return [new ServicedVehicle($asset)];
        }

        $words = array_unique(array_filter([$identifier, ...array_column($this->customFields->documentValues($deal), 'value')]));

        return [new ServicedVehicle(
            key: ServicedVehicle::keyOf($identifier),
            label: $words === [] ? null : Str::limit(implode(', ', $words), 250),
        )];
    }
}
