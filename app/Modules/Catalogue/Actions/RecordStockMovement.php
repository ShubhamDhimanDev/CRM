<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Enums\StockMovementKind;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\StockMovement;
use App\Modules\Platform\Data\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Writes a new quantity on hand together with the movement that explains it
 * (DES-0027). Call it inside the transaction that holds the lock on the item.
 */
class RecordStockMovement
{
    /**
     * What a `decimal(15, 4)` column holds.
     */
    private const string MAX = '99999999999.9999';

    /**
     * @param  Decimal  $change  Below zero for what is taken
     * @param  Model|null  $source  The document that moved the stock
     *
     * @throws ValidationException keyed `quantity` when no column could hold the quantity
     */
    public function handle(CatalogueItem $item, StockMovementKind $kind, Decimal $change, ?string $note, ?int $actorId, ?Model $source = null): StockMovement
    {
        $balance = (new Decimal($item->stock_quantity ?? '0'))->add($change)->round(4);

        if ($balance->compare(self::MAX) > 0 || $balance->compare('-'.self::MAX) < 0) {
            throw ValidationException::withMessages(['quantity' => __('The quantity is too large.')]);
        }

        $item->stock_quantity = $balance->value;
        $item->save();

        return StockMovement::query()->create([
            'catalogue_item_id' => $item->id,
            'kind' => $kind,
            'quantity' => $change->round(4)->value,
            'balance' => $balance->value,
            'note' => $note,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'created_by' => $actorId,
        ]);
    }
}
