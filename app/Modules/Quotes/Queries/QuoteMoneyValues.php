<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Platform\Contracts\StoresMoneyValues;
use App\Modules\Quotes\Models\Quote;

/**
 * Whether any quote exists (DES-0002 P9): once one does, the install
 * currency and the tax basis of amounts can no longer change.
 */
final class QuoteMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return Quote::query()->exists();
    }
}
