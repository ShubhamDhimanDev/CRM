<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Support\Facades\DB;

/**
 * Takes an item out of the catalogue (never deleted): it is no longer offered,
 * keeps its SKU, and quotes and invoices that use it stay as they are.
 * Audited through `RecordsAudit`. The caller authorises
 * `catalogue.item.update`.
 *
 * @see UnarchiveItem
 */
class ArchiveItem
{
    public function handle(?User $actor, CatalogueItem $item): CatalogueItem
    {
        return DB::transaction(function () use ($actor, $item): CatalogueItem {
            $item = CatalogueItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! $item->isArchived()) {
                $item->fill(['archived_at' => now(), 'updated_by' => $actor?->id])->save();
            }

            return $item;
        });
    }
}
