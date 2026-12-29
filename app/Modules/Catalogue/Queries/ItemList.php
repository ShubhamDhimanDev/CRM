<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Enums\ItemAvailability;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Enums\StockLevel;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Lists\ActiveFilter;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The `catalogue.items` list (DES-0009 "Catalogue"), by name and without
 * archived items unless asked for. The cost price column and filter need
 * `catalogue.item.view_cost`, and with the column goes sorting and exporting
 * by it. Custom fields are added by the list registry.
 */
class ItemList
{
    public const string KEY = 'catalogue.items';

    public function __construct(private readonly Settings $settings) {}

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: CatalogueItem::class,
            viewPermission: CatalogueItem::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('name', __('Name')),
                ListColumn::attribute('sku', __('SKU'), nullable: true),
                $this->labelColumn('type', __('Type'), fn (CatalogueItem $item): string => __($item->type->label()), sort: 'type'),
                ListColumn::attribute('unit', __('Unit'), sortable: false),
                ListColumn::attribute('sell_price', __('Sell price'), ListFieldType::Money),
                ListColumn::attribute('cost_price', __('Cost price'), ListFieldType::Money, nullable: true, permission: CatalogueItem::VIEW_COST_PERMISSION),
                $this->labelColumn('tax_rate', __('Tax rate'), $this->taxRateName(...)),
                new ListColumn(
                    key: 'stock',
                    label: __('Stock'),
                    type: ListFieldType::Number,
                    value: fn (Model $item): ?float => $item instanceof CatalogueItem && $item->stock_quantity !== null ? (float) $item->stock_quantity : null,
                    sort: ListColumn::nullSafeSort('stock_quantity', ListFieldType::Number),
                ),
                $this->labelColumn('status', __('Status'), fn (CatalogueItem $item): string => __($item->availability()->label())),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('updated_at', __('Changed'), ListFieldType::Date),
            ],
            filters: [
                ListFilters::text('name', __('Name'), 'name', [FilterOperator::Contains, FilterOperator::StartsWith]),
                ListFilters::text('sku', __('SKU'), 'sku', [FilterOperator::Equals, FilterOperator::StartsWith, FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                ListFilters::options('type', __('Type'), 'type', array_map(
                    fn (ItemType $type): array => ['value' => $type->value, 'label' => __($type->label())],
                    ItemType::cases(),
                )),
                ListFilters::money('sell_price', __('Sell price'), 'sell_price'),
                ListFilters::money('cost_price', __('Cost price'), 'cost_price', nullable: true, permission: CatalogueItem::VIEW_COST_PERMISSION),
                $this->taxRateFilter(),
                $this->stockFilter(),
                $this->statusFilter(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
                ListFilters::date('updated_at', __('Changed'), 'updated_at'),
            ],
            defaultColumns: ['name', 'sku', 'type', 'sell_price', 'tax_rate', 'status'],
            defaultSort: new ListSort('name', 'asc'),
            defaultFilters: [new ActiveFilter('status', FilterOperator::IsAnyOf, [ItemAvailability::Active->value, ItemAvailability::Off->value])],
            searchProvider: ItemSearch::class,
            exportPermission: CatalogueItem::VIEW_PERMISSION,
        );
    }

    /**
     * @param  Closure(CatalogueItem): string  $text
     * @param  string|null  $sort  The column it sorts by
     */
    private function labelColumn(string $key, string $label, Closure $text, ?string $sort = null): ListColumn
    {
        return new ListColumn(
            key: $key,
            label: $label,
            type: ListFieldType::Select,
            value: fn (Model $item): ?array => $item instanceof CatalogueItem ? [['label' => $text($item)]] : null,
            sort: $sort === null ? null : ListColumn::plainSort($sort),
        );
    }

    /**
     * The rate that applies: the item's own, else the default one.
     */
    private function taxRateName(CatalogueItem $item): string
    {
        $tax = $this->settings->get(TaxSettings::class);
        $key = $item->tax_rate_key ?? $tax->default_rate_key;

        return $tax->rate($key)['name'] ?? $key;
    }

    /**
     * Items a rate applies to: also those without a rate of their own when
     * the default rate is chosen.
     */
    private function taxRateFilter(): ListFilter
    {
        return new ListFilter(
            key: 'tax_rate',
            label: __('Tax rate'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $tax = $this->settings->get(TaxSettings::class);
                $keys = (array) $value;

                if ($keys === [] || array_any($keys, fn (string $key): bool => $tax->rate($key) === null)) {
                    throw new InvalidArgumentException('Choose tax rates from the list.');
                }

                return $query->where(fn (Builder $items): Builder => $items
                    ->whereIn($items->qualifyColumn('tax_rate_key'), $keys)
                    ->when(in_array($tax->default_rate_key, $keys, true), fn (Builder $query): Builder => $query->orWhereNull($query->qualifyColumn('tax_rate_key'))));
            },
            options: fn (array $active): array => array_map(
                fn (array $rate): array => ['value' => $rate['key'], 'label' => $rate['name']],
                $this->settings->get(TaxSettings::class)->rates,
            ),
        );
    }

    private function stockFilter(): ListFilter
    {
        return new ListFilter(
            key: 'stock',
            label: __('Stock'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $chosen = array_map(StockLevel::tryFrom(...), (array) $value);

                if ($chosen === [] || in_array(null, $chosen, true)) {
                    throw new InvalidArgumentException('Choose stock levels from the list.');
                }

                return $query->where(function (Builder $items) use ($chosen): void {
                    $onHand = $items->qualifyColumn('stock_quantity');
                    $lowAt = $items->qualifyColumn('stock_low_at');

                    foreach ($chosen as $level) {
                        $items->orWhere(fn (Builder $query): Builder => match ($level) {
                            StockLevel::NotCounted => $query->whereNull($onHand),
                            StockLevel::Out => $query->where($onHand, '<=', 0),
                            StockLevel::Low => $query->where($onHand, '>', 0)->whereColumn($onHand, '<=', $lowAt),
                            StockLevel::InStock => $query->where($onHand, '>', 0)
                                ->where(fn (Builder $enough): Builder => $enough->whereNull($lowAt)->orWhereColumn($onHand, '>', $lowAt)),
                        });
                    }
                });
            },
            options: array_map(
                fn (StockLevel $level): array => ['value' => $level->value, 'label' => __($level->label())],
                StockLevel::cases(),
            ),
        );
    }

    private function statusFilter(): ListFilter
    {
        return new ListFilter(
            key: 'status',
            label: __('Status'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $chosen = array_map(ItemAvailability::tryFrom(...), (array) $value);

                if ($chosen === [] || in_array(null, $chosen, true)) {
                    throw new InvalidArgumentException('Choose statuses from the list.');
                }

                return $query->where(function (Builder $items) use ($chosen): void {
                    foreach ($chosen as $status) {
                        $items->orWhere(fn (Builder $query): Builder => $status === ItemAvailability::Archived
                            ? $query->whereNotNull($query->qualifyColumn('archived_at'))
                            : $query->whereNull($query->qualifyColumn('archived_at'))->where($query->qualifyColumn('is_active'), $status === ItemAvailability::Active));
                    }
                });
            },
            options: array_map(
                fn (ItemAvailability $status): array => ['value' => $status->value, 'label' => __($status->label())],
                ItemAvailability::cases(),
            ),
        );
    }
}
