<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Data\Settings\CompanyAssetSettings;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Support\Collection;

/**
 * What a company owns, as pages, deals and documents show it (DES-0026).
 */
class CompanyAssets
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
    ) {}

    public function labels(): CompanyAssetSettings
    {
        return $this->settings->get(CompanyAssetSettings::class);
    }

    /**
     * Those in use first, by identifier.
     *
     * @return list<array{id: int, identifier: string, name: string|null, notes: string|null, isArchived: bool, customFields: array<string, mixed>}>
     */
    public function of(Company $company): array
    {
        $assets = $company->assets()
            ->with(['customFieldValues', 'customFieldMultiValues'])
            ->orderByRaw('case when archived_at is null then 0 else 1 end')
            ->orderBy('identifier')
            ->orderBy('id')
            ->get();

        return array_values($assets->map(fn (CompanyAsset $asset): array => [
            'id' => $asset->id,
            'identifier' => $asset->identifier,
            'name' => $asset->name,
            'notes' => $asset->notes,
            'isArchived' => $asset->archived_at !== null,
            'customFields' => $asset->customFields(),
        ])->all());
    }

    /**
     * One row of a document that names them, such as "Vehicles: ABC123,
     * Toyota, HiLux"; null when there are none. A semicolon parts them.
     *
     * @param  Collection<int, CompanyAsset>  $assets
     * @return array{label: string, value: string}|null
     */
    public function documentDetail(Collection $assets): ?array
    {
        if ($assets->isEmpty()) {
            return null;
        }

        $labels = $this->labels();
        $texts = $assets->map(fn (CompanyAsset $asset): string => implode(', ', array_filter([
            $asset->identifier,
            $asset->name,
            ...array_column($this->customFields->documentValues($asset), 'value'),
        ])));

        return ['label' => $assets->count() === 1 ? $labels->singular : $labels->plural, 'value' => $texts->implode('; ')];
    }
}
