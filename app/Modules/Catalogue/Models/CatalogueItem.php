<?php

namespace App\Modules\Catalogue\Models;

use App\Models\User;
use App\Modules\Catalogue\Database\Factories\CatalogueItemFactory;
use App\Modules\Catalogue\Enums\ItemAvailability;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Platform\Contracts\Concerns\HasCustomFields;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product or service (DES-0009 "Catalogue", #38). Morph alias
 * `catalogue.item`; custom fields hold details such as a brand or size.
 *
 * Prices are in the install currency and include tax or not as
 * `platform.tax` says. `tax_rate_key` null means the default rate.
 * `cost_price` is only for holders of `catalogue.item.view_cost`. Archived,
 * never deleted.
 *
 * @property int $id
 * @property ItemType $type
 * @property string|null $sku
 * @property string|null $sku_normalized
 * @property string $name
 * @property string|null $description
 * @property string|null $unit
 * @property Money|null $cost_price
 * @property Money $sell_price
 * @property string|null $tax_rate_key
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $creator
 * @property-read User|null $updater
 */
#[Fillable(['type', 'sku', 'name', 'description', 'unit', 'cost_price', 'sell_price', 'tax_rate_key', 'is_active', 'archived_at', 'created_by', 'updated_by'])]
#[UseFactory(CatalogueItemFactory::class)]
class CatalogueItem extends Model
{
    /** @use HasFactory<CatalogueItemFactory> */
    use HasCustomFields, HasFactory, RecordsAudit;

    public const string ALIAS = 'catalogue.item';

    public const string VIEW_PERMISSION = 'catalogue.item.view';

    public const string VIEW_COST_PERMISSION = 'catalogue.item.view_cost';

    public const string UPDATE_PERMISSION = 'catalogue.item.update';

    /**
     * The form of a SKU that is unique and searched: `ab-1 ` and `AB-1` are
     * the same item.
     */
    public static function normalizeSku(?string $sku): ?string
    {
        $sku = mb_strtoupper(trim((string) $sku));

        return $sku === '' ? null : $sku;
    }

    public function availability(): ItemAvailability
    {
        return match (true) {
            $this->isArchived() => ItemAvailability::Archived,
            $this->is_active => ItemAvailability::Active,
            default => ItemAvailability::Off,
        };
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * The items a new quote or invoice line can use: active and not archived.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function offered(Builder $query): void
    {
        $query->where($query->qualifyColumn('is_active'), true)->whereNull($query->qualifyColumn('archived_at'));
    }

    /**
     * Setting the SKU sets its normalised copy too, so they cannot differ.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function sku(): Attribute
    {
        return Attribute::set(fn (?string $value): array => [
            'sku' => trim((string) $value) === '' ? null : trim((string) $value),
            'sku_normalized' => self::normalizeSku($value),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'cost_price' => AsMoney::class,
            'sell_price' => AsMoney::class,
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
