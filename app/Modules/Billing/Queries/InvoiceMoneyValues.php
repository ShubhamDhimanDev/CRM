<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Contracts\StoresMoneyValues;

/**
 * Whether any invoice exists (DES-0002 P9): once one does, the install
 * currency and the tax basis of amounts can no longer change.
 */
final class InvoiceMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return Invoice::query()->exists();
    }
}
