<?php

namespace App\Modules\Catalogue\Queries;

use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\TaxSettings;

/**
 * A catalogue item as the browser gets it. The key `costPrice` exists only
 * for a user who may see cost prices. The caller authorises viewing.
 */
class ItemDetails
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * For the item page.
     *
     * @return array<string, mixed>
     */
    public function handle(CatalogueItem $item, User $user): array
    {
        $item->loadMissing('updater:id,name');

        return [
            ...$this->forLine($item, $user),
            'stockLowAt' => $item->stock_low_at,
            'status' => $item->availability()->value,
            'isActive' => $item->is_active,
            'archivedAt' => $item->archived_at?->toIso8601String(),
            'createdAt' => $item->created_at?->toIso8601String(),
            'updatedAt' => $item->updated_at?->toIso8601String(),
            'updatedBy' => $item->updater?->name,
            'customFields' => $item->customFields(),
        ];
    }

    /**
     * What a quote or invoice line copies from it.
     *
     * @return array<string, mixed>
     */
    public function forLine(CatalogueItem $item, User $user): array
    {
        return [
            'id' => $item->id,
            'type' => $item->type->value,
            'sku' => $item->sku,
            'name' => $item->name,
            'description' => $item->description,
            'unit' => $item->unit,
            'sellPrice' => $item->sell_price->storageValue(),
            ...($user->can(CatalogueItem::VIEW_COST_PERMISSION) ? ['costPrice' => $item->cost_price?->storageValue()] : []),
            'taxRateKey' => $item->tax_rate_key,
            'stock' => self::stock($item),
        ];
    }

    /**
     * How many there are, or null when nobody counts them.
     *
     * @return array{onHand: string, level: string}|null
     */
    public static function stock(?CatalogueItem $item): ?array
    {
        return $item?->stock_quantity === null ? null : ['onHand' => $item->stock_quantity, 'level' => $item->stockLevel()->value];
    }

    /**
     * What the item form offers: the active rates, the rate the item keeps
     * after it was archived, and whether prices include tax.
     *
     * @return array{rates: list<array{key: string, name: string, percent: string, archived: bool}>, defaultRateKey: string, label: string, pricesIncludeTax: bool}
     */
    public function tax(?CatalogueItem $item = null): array
    {
        $tax = $this->settings->get(TaxSettings::class);

        return [
            'rates' => array_values(array_filter($tax->rates, fn (array $rate): bool => ! $rate['archived'] || $rate['key'] === $item?->tax_rate_key)),
            'defaultRateKey' => $tax->default_rate_key,
            'label' => $tax->tax_label,
            'pricesIncludeTax' => $tax->prices_include_tax,
        ];
    }
}
