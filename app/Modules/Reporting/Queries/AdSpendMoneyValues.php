<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Platform\Contracts\StoresMoneyValues;
use App\Modules\Reporting\Models\AdSpend;

/**
 * Whether any ad spend is stored (DES-0002 P9): it is in the install
 * currency, which can then no longer change.
 */
final class AdSpendMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return AdSpend::query()->exists();
    }
}
