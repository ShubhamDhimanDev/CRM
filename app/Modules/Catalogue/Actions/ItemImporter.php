<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\CatalogueModule;
use App\Modules\Catalogue\Data\ItemData;
use App\Modules\Catalogue\Enums\ItemAvailability;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Enums\StockMovementKind;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Actions\SaveCustomFieldValues;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportOption;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Imports\ImportRowResult;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Queries\ImportCustomFields;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Imports products and services from a CSV file such as a supplier's price
 * list (DES-0009 "Catalogue", #38). A row whose SKU is in the catalogue
 * changes that item, and its filled cells replace what the item has; any
 * other row adds an item. An empty cell changes nothing.
 *
 * A row without a SKU cannot be told from an item with the same name, so it
 * is rejected when there is one: importing a file twice adds nothing twice.
 */
class ItemImporter implements Importer
{
    private const string NAME = 'item.name';

    private const string SKU = 'item.sku';

    private const string TYPE = 'item.type';

    private const string SELL_PRICE = 'item.sell_price';

    private const string COST_PRICE = 'item.cost_price';

    private const string TAX_RATE = 'item.tax_rate';

    private const string UNIT = 'item.unit';

    private const string DESCRIPTION = 'item.description';

    private const string ACTIVE = 'item.active';

    private const string STOCK = 'item.stock';

    public function __construct(
        private readonly CreateItem $createItem,
        private readonly UpdateItem $updateItem,
        private readonly ChangeStock $changeStock,
        private readonly ImportCustomFields $customFields,
        private readonly SaveCustomFieldValues $saveCustomFieldValues,
        private readonly Settings $settings,
    ) {}

    public function key(): string
    {
        return 'catalogue.items';
    }

    public function label(): string
    {
        return __('Products and services');
    }

    public function module(): string
    {
        return CatalogueModule::key();
    }

    public function permission(): string
    {
        return CatalogueItem::UPDATE_PERMISSION;
    }

    public function recordType(): string
    {
        return CatalogueItem::ALIAS;
    }

    public function fields(User $user): array
    {
        $group = __('Product or service');

        return [
            new ImportField(self::NAME, __('Name'), $group, ['item', 'item name', 'product', 'product name', 'service', 'service name', 'title'], isRequired: true),
            new ImportField(self::SKU, __('SKU'), $group, ['code', 'item code', 'product code', 'part number', 'part no', 'stock code']),
            new ImportField(self::TYPE, __('Type'), $group, ['item type', 'product type']),
            new ImportField(self::SELL_PRICE, __('Sell price'), $group, ['price', 'unit price', 'retail price', 'selling price', 'rrp'], isRequired: true),
            ...($user->can(CatalogueItem::VIEW_COST_PERMISSION)
                ? [new ImportField(self::COST_PRICE, __('Cost price'), $group, ['cost', 'unit cost', 'buy price', 'purchase price'])]
                : []),
            new ImportField(self::TAX_RATE, __('Tax rate'), $group, ['tax', 'tax code']),
            new ImportField(self::UNIT, __('Unit'), $group, ['uom', 'unit of measure']),
            new ImportField(self::DESCRIPTION, __('Description'), $group, ['details', 'long description']),
            new ImportField(self::ACTIVE, __('Active'), $group, ['status', 'is active', 'enabled']),
            ...($user->can(CatalogueItem::UPDATE_STOCK_PERMISSION)
                ? [new ImportField(self::STOCK, __('Stock'), $group, ['stock on hand', 'on hand', 'quantity on hand', 'qty on hand', 'soh', 'stock level', 'in stock'])]
                : []),
            ...$this->customFields->fields(CatalogueItem::ALIAS, __('Custom fields')),
        ];
    }

    public function identifyingFields(): array
    {
        return [self::SKU, self::NAME];
    }

    public function options(): array
    {
        return [
            new ImportOption(
                key: 'type',
                label: __('Type of new items'),
                choices: array_map(fn (ItemType $type): array => ['value' => $type->value, 'label' => __($type->label())], ItemType::cases()),
                default: ItemType::Product->value,
                help: __('For rows that do not say whether they are a product or a service.'),
            ),
            new ImportOption(
                key: 'update_existing',
                label: __('Update existing items'),
                default: true,
                help: __('A row with the SKU of an item replaces its price and other details with those in the file. Empty cells change nothing. When off, rows of existing items are rejected.'),
            ),
        ];
    }

    public function import(ImportRow $row): ImportRowResult
    {
        return DB::transaction(function () use ($row): ImportRowResult {
            $item = $this->existing($row);
            $values = $this->customFields->values(CatalogueItem::ALIAS, $row);

            if ($item === null) {
                $created = $this->createItem->handle($row->user, $this->newItem($row));
                $this->saveCustomFieldValues->handle($created, $values, $row->user);
                $this->countStock($row, $created);

                return ImportRowResult::created();
            }

            $saved = $this->updateItem->handle($row->user, $item, $this->changedItem($row, $item));
            $changedFields = $values === [] ? [] : $this->saveCustomFieldValues->handle($saved, $values, $row->user);

            $stockChanged = $this->countStock($row, $saved);

            return $saved->wasChanged() || $changedFields !== [] || $stockChanged
                ? ImportRowResult::updated()
                : ImportRowResult::updated(__('Nothing to change: the item already had these details.'));
        });
    }

    /**
     * The item with the row's SKU, locked; null when the row is a new item.
     *
     * @throws ValidationException when the item must stay as it is
     */
    private function existing(ImportRow $row): ?CatalogueItem
    {
        $sku = CatalogueItem::normalizeSku($row->text(self::SKU));

        if ($sku === null) {
            $name = $row->text(self::NAME);

            if ($name !== null && CatalogueItem::query()->where('name', $name)->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['sku' => __('There is already an item with this name. Give the row its SKU to change that item.')]);
            }

            return null;
        }

        // Found first and then locked by its key, so that a new SKU locks nothing.
        $found = CatalogueItem::query()->where('sku_normalized', $sku)->first();
        $item = $found === null ? null : CatalogueItem::query()->lockForUpdate()->find($found->id);

        if ($item?->isArchived() === true) {
            throw ValidationException::withMessages(['sku' => __('The archived item ":name" already has this SKU.', ['name' => $item->name])]);
        }

        if ($item !== null && ! $row->isOn('update_existing')) {
            throw ValidationException::withMessages(['sku' => __('The item ":name" already has this SKU.', ['name' => $item->name])]);
        }

        return $item;
    }

    /**
     * @throws ValidationException
     */
    private function newItem(ImportRow $row): ItemData
    {
        $option = $row->options['type'] ?? null;

        return new ItemData(
            type: $this->type($row) ?? (is_string($option) ? ItemType::tryFrom($option) : null) ?? ItemType::Product,
            name: $row->text(self::NAME) ?? '',
            sellPrice: $this->price($row, self::SELL_PRICE) ?? '',
            sku: $row->text(self::SKU),
            description: $row->text(self::DESCRIPTION),
            unit: $row->text(self::UNIT),
            taxRateKey: $this->taxRateKey($row, null),
            isActive: $this->isActive($row) ?? true,
            includesCost: $row->text(self::COST_PRICE) !== null,
            costPrice: $this->price($row, self::COST_PRICE),
        );
    }

    /**
     * The item with the filled cells of the row in place of what it has.
     *
     * @throws ValidationException
     */
    private function changedItem(ImportRow $row, CatalogueItem $item): ItemData
    {
        return new ItemData(
            type: $this->type($row) ?? $item->type,
            name: $row->text(self::NAME) ?? $item->name,
            sellPrice: $this->price($row, self::SELL_PRICE) ?? $item->sell_price->storageValue(),
            sku: $item->sku,
            description: $row->text(self::DESCRIPTION) ?? $item->description,
            unit: $row->text(self::UNIT) ?? $item->unit,
            taxRateKey: $this->taxRateKey($row, $item),
            isActive: $this->isActive($row) ?? $item->is_active,
            includesCost: $row->text(self::COST_PRICE) !== null,
            costPrice: $this->price($row, self::COST_PRICE),
        );
    }

    /**
     * Sets the quantity on hand to that of the row.
     *
     * @return bool Whether that changed anything
     *
     * @throws ValidationException
     */
    private function countStock(ImportRow $row, CatalogueItem $item): bool
    {
        $quantity = $this->price($row, self::STOCK);

        if ($quantity === null || ($item->stock_quantity !== null && is_numeric($quantity) && preg_match('/^\d+(\.\d+)?$/D', $quantity) === 1 && (new Decimal($item->stock_quantity))->compare($quantity) === 0)) {
            return false;
        }

        $this->changeStock->handle($row->user, $item, StockMovementKind::Count, $quantity, __('Import'));

        return true;
    }

    /**
     * A price as people type it, such as `$1,250.50`; `ItemRules` refuses
     * what is no price.
     */
    private function price(ImportRow $row, string $field): ?string
    {
        $text = $row->text($field);

        return $text === null ? null : ImportCustomFields::number($text);
    }

    /**
     * @throws ValidationException keyed `type`
     */
    private function type(ImportRow $row): ?ItemType
    {
        $text = $row->text(self::TYPE);

        if ($text === null) {
            return null;
        }

        return array_find(ItemType::cases(), fn (ItemType $type): bool => $this->isSame($text, $type->value, __($type->label())))
            ?? throw ValidationException::withMessages(['type' => __('The type must be one of: :types.', [
                'types' => implode(', ', array_map(fn (ItemType $type): string => __($type->label()), ItemType::cases())),
            ])]);
    }

    /**
     * Yes or no, or the status as an exported list has it.
     *
     * @throws ValidationException keyed `is_active`
     */
    private function isActive(ImportRow $row): ?bool
    {
        $text = $row->text(self::ACTIVE);

        if ($text === null) {
            return null;
        }

        return match (true) {
            $this->isSame($text, ItemAvailability::Active->value, __(ItemAvailability::Active->label())) => true,
            $this->isSame($text, ItemAvailability::Off->value, __(ItemAvailability::Off->label())) => false,
            default => filter_var($text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw ValidationException::withMessages(['is_active' => __('Whether the item is active must be yes or no.')]),
        };
    }

    /**
     * The key of the rate named in the row, by its key or its name. A row
     * that names the rate the item already has changes nothing, as an exported
     * list does: the item goes on following the default rate, or keeps a rate
     * that was archived since, also when another rate has the same name now.
     *
     * @throws ValidationException keyed `tax_rate_key`
     */
    private function taxRateKey(ImportRow $row, ?CatalogueItem $item): ?string
    {
        $text = $row->text(self::TAX_RATE);

        if ($text === null) {
            return $item?->tax_rate_key;
        }

        $tax = $this->settings->get(TaxSettings::class);
        $rates = $tax->activeRates();
        $current = $item === null ? null : $tax->rate($item->tax_rate_key ?? $tax->default_rate_key);

        if ($current !== null && $this->isSame($text, $current['key'], $current['name']) && ! array_any($rates, fn (array $rate): bool => $rate['key'] === $text)) {
            return $item->tax_rate_key;
        }

        $keys = array_column(array_filter($rates, fn (array $rate): bool => $rate['key'] === $text), 'key')
            ?: array_column(array_filter($rates, fn (array $rate): bool => $this->isSame($text, $rate['name'])), 'key');

        if (count($keys) !== 1) {
            throw ValidationException::withMessages(['tax_rate_key' => $keys === []
                ? __('There is no tax rate ":rate".', ['rate' => $text])
                : __('More than one tax rate is called ":rate".', ['rate' => $text])]);
        }

        return $item !== null && $item->tax_rate_key === null && $keys[0] === $tax->default_rate_key ? null : $keys[0];
    }

    private function isSame(string $text, string ...$names): bool
    {
        return array_any($names, fn (string $name): bool => mb_strtolower($name) === mb_strtolower($text));
    }
}
