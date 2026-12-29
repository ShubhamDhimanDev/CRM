<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Contracts\StoresMoneyValues;

/**
 * Whether any company has a credit limit (DES-0002 P9): once one does, the
 * install currency can no longer change. Deleted companies count too.
 */
final class CompanyMoneyValues implements StoresMoneyValues
{
    public function hasStoredMoneyValues(): bool
    {
        return Company::query()->withTrashed()->whereNotNull('credit_limit')->exists();
    }
}
