<?php

namespace App\Modules\Catalogue\Queries;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Contracts\StoresMoneyValues;

/**
 * Whether the catalogue has any item (DES-0002 P9): once one exists, the
 * install currency and the tax basis of amounts can no longer change.
 * Archived items count too; their prices are still stored.
 */
final class CatalogueMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return CatalogueItem::query()->exists();
    }
}
