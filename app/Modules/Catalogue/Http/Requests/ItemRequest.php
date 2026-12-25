<?php

namespace App\Modules\Catalogue\Http\Requests;

use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the shape of the item form. `ItemRules` checks the values, and
 * `SaveCustomFieldValues` the custom fields. The controller authorises. A
 * cost price is refused from a user who may not see cost prices.
 */
class ItemRequest extends FormRequest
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
            'type' => ['required', Rule::enum(ItemType::class)],
            'name' => ['required', 'string'],
            'sku' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'unit' => ['nullable', 'string'],
            'sell_price' => ['required', 'string'],
            'cost_price' => $this->mayEnterCost() ? ['nullable', 'string'] : ['prohibited'],
            'tax_rate_key' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }

    public function toData(): ItemData
    {
        $text = fn (string $key): ?string => is_string($value = $this->validated($key)) ? $value : null;

        return new ItemData(
            type: ItemType::from((string) $text('type')),
            name: (string) $text('name'),
            sellPrice: (string) $text('sell_price'),
            sku: $text('sku'),
            description: $text('description'),
            unit: $text('unit'),
            taxRateKey: $text('tax_rate_key'),
            isActive: $this->boolean('is_active'),
            includesCost: $this->mayEnterCost() && $this->has('cost_price'),
            costPrice: $text('cost_price'),
        );
    }

    /**
     * The custom field values sent, by field key; null when none were.
     *
     * @return array<string, mixed>|null
     */
    public function customFieldValues(): ?array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : null;
    }

    private function mayEnterCost(): bool
    {
        return $this->user()?->can(CatalogueItem::VIEW_COST_PERMISSION) === true;
    }
}
