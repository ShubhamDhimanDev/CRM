<?php

namespace App\Modules\Billing\Access;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Contracts\DealDeletionGuard;
use App\Modules\Pipelines\Models\Deal;

/**
 * A deal with an issued invoice cannot be deleted, also when that is paid or
 * void: the invoice is a tax record (DES-0011 V8). Drafts do not count, they
 * are discarded with the deal.
 */
class DealsWithInvoices implements DealDeletionGuard
{
    public function refusal(Deal $deal): ?string
    {
        $count = Invoice::query()->where('deal_id', $deal->id)->whereNotIn('status', [InvoiceStatus::Draft, InvoiceStatus::Discarded])->count();

        return $count === 0 ? null : trans_choice('This deal has :count issued invoice and cannot be deleted.|This deal has :count issued invoices and cannot be deleted.', $count, ['count' => $count]);
    }
}
