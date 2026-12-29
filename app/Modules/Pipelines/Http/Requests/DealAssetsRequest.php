<?php

namespace App\Modules\Pipelines\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Every asset a deal should have. `SetDealAssets` checks that they belong to
 * the customer's company. The controller authorises.
 */
class DealAssetsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'asset_ids' => ['present', 'array', 'max:200'],
            'asset_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function assetIds(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('asset_ids')));
    }
}
