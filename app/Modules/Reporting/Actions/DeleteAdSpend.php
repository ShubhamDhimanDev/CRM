<?php

namespace App\Modules\Reporting\Actions;

use App\Modules\Reporting\Models\AdSpend;
use Illuminate\Support\Facades\DB;

/**
 * Deletes ad spend that was entered by mistake. The audit log keeps what it
 * was. The caller authorises `reporting.ad_spend.update`.
 */
class DeleteAdSpend
{
    public function handle(AdSpend $spend): void
    {
        DB::transaction(fn () => $spend->delete());
    }
}
