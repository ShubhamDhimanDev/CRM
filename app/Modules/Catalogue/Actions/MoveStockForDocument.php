<?php

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Enums\StockMovementKind;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\StockMovement;
use App\Modules\Platform\Data\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Takes what a document sells off the stock, and puts it back (DES-0027).
 * Each happens once per document and item, however often it is called. Items
 * whose stock is not counted are left alone. The stock may go below zero: the
 * sale has happened, so the count was wrong.
 */
class MoveStockForDocument
{
    public function __construct(private readonly RecordStockMovement $recordStockMovement) {}

    /**
     * @param  iterable<array{itemId: int|null, quantity: numeric-string}>  $lines
     * @param  string  $label  What the history calls the document, such as its number
     */
    public function take(Model $document, iterable $lines, string $label, ?int $actorId): void
    {
        $quantities = [];

        foreach ($lines as ['itemId' => $itemId, 'quantity' => $quantity]) {
            if ($itemId !== null) {
                $quantities[$itemId] = ($quantities[$itemId] ?? new Decimal('0'))->sub($quantity);
            }
        }

        $this->move($document, StockMovementKind::Sold, $quantities, $label, $actorId);
    }

    /**
     * Puts back exactly what `take()` took.
     */
    public function giveBack(Model $document, string $label, ?int $actorId): void
    {
        $quantities = [];

        foreach ($this->movements($document, StockMovementKind::Sold)->get() as $movement) {
            $quantities[$movement->catalogue_item_id] = (new Decimal('0'))->sub($movement->quantity);
        }

        $this->move($document, StockMovementKind::Returned, $quantities, $label, $actorId);
    }

    /**
     * @param  array<int, Decimal>  $quantities  By item
     */
    private function move(Model $document, StockMovementKind $kind, array $quantities, string $label, ?int $actorId): void
    {
        if ($quantities === []) {
            return;
        }

        DB::transaction(function () use ($document, $kind, $quantities, $label, $actorId): void {
            // In one order, so that two documents never wait for each other.
            $items = CatalogueItem::query()->whereKey(array_keys($quantities))->orderBy('id')->lockForUpdate()->get();
            $moved = $this->movements($document, $kind)->pluck('catalogue_item_id')->all();

            foreach ($items as $item) {
                if ($item->stock_quantity !== null && ! in_array($item->id, $moved, true)) {
                    $this->recordStockMovement->handle($item, $kind, $quantities[$item->id], $label, $actorId, $document);
                }
            }
        }, attempts: 3);
    }

    /**
     * @return Builder<StockMovement>
     */
    private function movements(Model $document, StockMovementKind $kind): Builder
    {
        return StockMovement::query()
            ->where('source_type', $document->getMorphClass())
            ->where('source_id', $document->getKey())
            ->where('kind', $kind);
    }
}
