<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Catalogue\Models\StockMovement;

/**
 * The latest changes of the quantity on hand, the last one first, for the
 * item page. The caller authorises viewing the item.
 */
class StockHistory
{
    public const int LIMIT = 20;

    /**
     * @return list<array{id: int, kind: string, label: string, quantity: string, balance: string, note: string|null, createdBy: string|null, createdAt: string|null}>
     */
    public function handle(CatalogueItem $item): array
    {
        return array_values(StockMovement::query()
            ->with('creator:id,name')
            ->where('catalogue_item_id', $item->id)
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'kind' => $movement->kind->value,
                'label' => __($movement->kind->label()),
                'quantity' => $movement->quantity,
                'balance' => $movement->balance,
                'note' => $movement->note,
                'createdBy' => $movement->creator?->name,
                'createdAt' => $movement->created_at?->toIso8601String(),
            ])
            ->all());
    }
}
