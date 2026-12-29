<?php

namespace App\Modules\Catalogue\Models;

use App\Models\User;
use App\Modules\Catalogue\Enums\StockMovementKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change of the quantity on hand (DES-0027). Morph alias
 * `catalogue.stock_movement`. Never changed or deleted.
 *
 * `quantity` is what was added, below zero for what was taken, and `balance`
 * the quantity on hand after it. `source_type` and `source_id` name the
 * document that moved the stock, `note` says it in words.
 *
 * @property int $id
 * @property int $catalogue_item_id
 * @property StockMovementKind $kind
 * @property numeric-string $quantity
 * @property numeric-string $balance
 * @property string|null $note
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property-read CatalogueItem $item
 * @property-read User|null $creator
 */
#[Fillable(['catalogue_item_id', 'kind', 'quantity', 'balance', 'note', 'source_type', 'source_id', 'created_by'])]
class StockMovement extends Model
{
    public const string ALIAS = 'catalogue.stock_movement';

    public const null UPDATED_AT = null;

    protected $table = 'catalogue_stock_movements';

    /**
     * @return BelongsTo<CatalogueItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogueItem::class, 'catalogue_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'catalogue_item_id' => 'integer',
            'kind' => StockMovementKind::class,
            'quantity' => 'decimal:4',
            'balance' => 'decimal:4',
            'source_id' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
