<?php

namespace App\Modules\Catalogue\Actions;

use App\Models\User;
use App\Modules\Catalogue\Models\CatalogueItem;
use Illuminate\Support\Facades\DB;

/**
 * Puts an archived item back. It is offered again unless it was switched off.
 * Audited through `RecordsAudit`. The caller authorises
 * `catalogue.item.update`.
 */
class UnarchiveItem
{
    public function handle(?User $actor, CatalogueItem $item): CatalogueItem
    {
        return DB::transaction(function () use ($actor, $item): CatalogueItem {
            $item = CatalogueItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->isArchived()) {
                $item->fill(['archived_at' => null, 'updated_by' => $actor?->id])->save();
            }

            return $item;
        });
    }
}
