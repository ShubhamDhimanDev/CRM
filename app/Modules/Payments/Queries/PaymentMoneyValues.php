<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Payments\Models\Payment;
use App\Modules\Platform\Contracts\StoresMoneyValues;

/**
 * Whether any payment exists (DES-0002 P9): once one does, the install
 * currency and the tax basis of amounts can no longer change.
 */
final class PaymentMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return Payment::query()->exists();
    }
}
