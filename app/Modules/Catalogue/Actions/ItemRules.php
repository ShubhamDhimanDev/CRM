<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * What a catalogue item must fulfil, shared by `CreateItem` and `UpdateItem`.
 */
class ItemRules
{
    use MoneyRules;

    public const int NAME_MAX = 255;

    public const int SKU_MAX = 64;

    public const int UNIT_MAX = 20;

    public const int DESCRIPTION_MAX = 5_000;

    public function __construct(private readonly Settings $settings) {}

    /**
     * The columns to store. Call it inside the transaction that saves them.
     *
     * @param  CatalogueItem|null  $item  The item being changed, locked
     * @return array<string, mixed>
     *
     * @throws ValidationException keyed by column
     */
    public function attributes(ItemData $data, ?CatalogueItem $item = null): array
    {
        $optional = fn (?string $text): ?string => trim((string) $text) === '' ? null : trim((string) $text);
        $attributes = [
            'type' => $data->type,
            'name' => trim($data->name),
            'sku' => $optional($data->sku),
            'description' => $optional($data->description),
            'unit' => $optional($data->unit),
            'sell_price' => trim($data->sellPrice),
            'tax_rate_key' => $optional($data->taxRateKey),
            'is_active' => $data->isActive,
            ...($data->includesCost ? ['cost_price' => $optional($data->costPrice)] : []),
        ];

        Validator::make($attributes, [
            'type' => [$this->keepsStock($item)],
            'name' => ['required', 'string', 'max:'.self::NAME_MAX],
            'sku' => ['nullable', 'string', 'max:'.self::SKU_MAX, $this->freeSku($item)],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'unit' => ['nullable', 'string', 'max:'.self::UNIT_MAX],
            'sell_price' => ['required', ...$this->priceRules(), $this->currencyIsSet()],
            'cost_price' => ['nullable', ...$this->priceRules()],
            'tax_rate_key' => ['nullable', 'string', $this->offeredTaxRate($item)],
        ])->validate();

        return $attributes;
    }

    /**
     * For a SKU another user took at the same moment.
     */
    public static function skuTaken(): ValidationException
    {
        return ValidationException::withMessages(['sku' => __('Another item already has this SKU.')]);
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function freeSku(?CatalogueItem $item): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item): void {
            $sku = CatalogueItem::normalizeSku(is_string($value) ? $value : null);

            // Upper-casing can make a text longer.
            if (mb_strlen((string) $sku) > self::SKU_MAX) {
                $fail(__('Enter a SKU of at most :max characters.', ['max' => self::SKU_MAX]));

                return;
            }

            $other = CatalogueItem::query()->where('sku_normalized', $sku)->when($item, fn ($query) => $query->whereKeyNot($item?->id))->first();

            if ($other !== null) {
                $fail($other->isArchived()
                    ? __('The archived item ":name" already has this SKU.', ['name' => $other->name])
                    : __('The item ":name" already has this SKU.', ['name' => $other->name]));
            }
        };
    }

    /**
     * Services have no stock.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function keepsStock(?CatalogueItem $item): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item): void {
            if ($value === ItemType::Service && $item?->stock_quantity !== null) {
                $fail(__('The stock of this product is counted. Stop counting it before you make it a service.'));
            }
        };
    }

    /**
     * An item may keep a rate that was archived after it was chosen.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function offeredTaxRate(?CatalogueItem $item): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($item): void {
            $offered = array_column($this->settings->get(TaxSettings::class)->activeRates(), 'key');

            if ($value !== $item?->tax_rate_key && ! in_array($value, $offered, true)) {
                $fail(__('Choose a tax rate from the list.'));
            }
        };
    }

    /**
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function currencyIsSet(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->settings->get(RegionalSettings::class)->currency === null) {
                $fail(__('Set the currency in the regional settings before entering prices.'));
            }
        };
    }
}
