<?php

namespace App\Modules\Pipelines\Contracts;

use App\Modules\Pipelines\Models\Deal;

/**
 * Lets another module refuse to delete a deal (DES-0007 amendment by
 * DES-0011): for example Billing, while the deal has an issued invoice.
 * Registered with `DealDeletionGuards`; `DeleteDeal` asks every guard first.
 */
interface DealDeletionGuard
{
    /**
     * Why the deal cannot be deleted, or null when this module does not mind.
     */
    public function refusal(Deal $deal): ?string;
}
