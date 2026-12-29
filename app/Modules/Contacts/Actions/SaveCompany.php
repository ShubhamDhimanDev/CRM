<?php

namespace App\Modules\Contacts\Actions;

use App\Models\User;
use App\Modules\Contacts\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Adds a company or replaces its details (DES-0026). A new one belongs to the
 * actor and their team. Its payment terms are left alone: `SetCompanyTerms`
 * changes those. The caller authorises, and saves custom fields and tags.
 */
class SaveCompany
{
    /**
     * @param  array<string, mixed>  $details  By column; those left out become empty
     *
     * @throws ValidationException keyed by column
     */
    public function handle(?User $actor, ?Company $company, array $details): Company
    {
        $attributes = [];

        foreach (array_keys(self::rules()) as $column) {
            $value = $details[$column] ?? null;
            $attributes[$column] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        if ($attributes['country_code'] !== null) {
            $attributes['country_code'] = strtoupper($attributes['country_code']);
        }

        Validator::make($attributes, self::rules())->validate();

        return DB::transaction(function () use ($actor, $company, $attributes): Company {
            $company = $company === null
                ? new Company(['owner_id' => $actor?->id, 'team_id' => $actor?->primary_team_id, 'created_by' => $actor?->id])
                : Company::query()->lockForUpdate()->findOrFail($company->id);
            $company->fill($attributes)->save();

            return $company;
        });
    }

    /**
     * @return array<string, list<string>>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'business_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', 'size:2', 'alpha:ascii'],
        ];
    }
}
