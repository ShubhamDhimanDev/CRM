<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Data\Settings\CompanyAssetSettings;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds something a company owns, such as a vehicle, or changes it (DES-0026).
 * Its identifier is unique within the company, so that nobody adds the same
 * one twice; letter case does not count. The caller
 * authorises `update` on the company and saves custom fields.
 */
class SaveCompanyAsset
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * @throws ValidationException keyed `identifier`, `name` or `notes`
     */
    public function handle(?User $actor, Company $company, ?CompanyAsset $asset, string $identifier, ?string $name, ?string $notes): CompanyAsset
    {
        $tidy = fn (?string $value): ?string => trim((string) $value) === '' ? null : trim((string) $value);
        $attributes = ['identifier' => $tidy($identifier), 'name' => $tidy($name), 'notes' => $tidy($notes)];
        $labels = $this->settings->get(CompanyAssetSettings::class);

        Validator::make($attributes, [
            'identifier' => ['required', 'string', 'max:50'],
            'name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], attributes: ['identifier' => mb_strtolower($labels->identifier)])->validate();

        return DB::transaction(function () use ($actor, $company, $asset, $attributes): CompanyAsset {
            // The company is locked, so that two people cannot add the same one.
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $same = $company->assets()
                ->whereRaw('lower(identifier) = ?', [mb_strtolower((string) $attributes['identifier'])])
                ->when($asset !== null, fn ($query) => $query->whereKeyNot($asset?->id))
                ->first();

            if ($same !== null) {
                throw ValidationException::withMessages(['identifier' => $same->archived_at === null
                    ? __('This company already has :identifier.', ['identifier' => $same->identifier])
                    : __('This company already has :identifier, out of use. Take it back into use instead.', ['identifier' => $same->identifier]),
                ]);
            }

            $asset = $asset === null
                ? new CompanyAsset(['company_id' => $company->id, 'created_by' => $actor?->id])
                : $company->assets()->lockForUpdate()->findOrFail($asset->id);
            $asset->fill($attributes)->save();

            return $asset;
        });
    }
}
