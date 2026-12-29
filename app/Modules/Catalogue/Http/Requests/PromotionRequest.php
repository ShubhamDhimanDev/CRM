<?php

namespace App\Modules\Catalogue\Http\Requests;

use App\Modules\Catalogue\Actions\SavePromotion;
use App\Modules\Catalogue\Data\PromotionData;
use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the shape of the promotion form; `SavePromotion` checks the
 * values. The controller authorises.
 */
class PromotionRequest extends FormRequest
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
            'name' => ['required', 'string'],
            'kind' => ['required', Rule::enum(PromotionKind::class)],
            'buy_quantity' => ['nullable', 'string'],
            'pay_quantity' => ['nullable', 'string'],
            'amount_off' => ['nullable', 'string'],
            'percent' => ['nullable', 'string'],
            'scope' => ['required', Rule::enum(PromotionScope::class)],
            'item_ids' => ['array', 'list', 'max:'.SavePromotion::ITEMS_MAX],
            'item_ids.*' => ['integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function toData(): PromotionData
    {
        $text = fn (string $key): ?string => is_string($value = $this->validated($key)) ? $value : null;

        return new PromotionData(
            name: (string) $text('name'),
            kind: PromotionKind::from((string) $text('kind')),
            scope: PromotionScope::from((string) $text('scope')),
            startsOn: (string) $text('starts_on'),
            endsOn: $text('ends_on'),
            isActive: $this->boolean('is_active'),
            buyQuantity: $text('buy_quantity'),
            payQuantity: $text('pay_quantity'),
            amountOff: $text('amount_off'),
            percent: $text('percent'),
            itemIds: array_values(array_map(intval(...), array_filter((array) $this->validated('item_ids'), is_numeric(...)))),
        );
    }
}
