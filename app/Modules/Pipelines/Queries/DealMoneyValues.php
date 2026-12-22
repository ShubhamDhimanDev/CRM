<?php

namespace App\Modules\Pipelines\Queries;

use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\StoresMoneyValues;

/**
 * Whether any deal has a value (DES-0002 P9): once one does, the install
 * currency and the tax basis of amounts can no longer change. Deleted deals
 * count too; their values are still stored.
 */
final class DealMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return Deal::query()->withTrashed()->whereNotNull('value')->exists();
    }
}
