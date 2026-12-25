<?php

namespace App\Modules\Billing\Listeners;

use App\Modules\Billing\Actions\DiscardInvoiceDraft;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Events\DealDeleted;
use Illuminate\Validation\ValidationException;

/**
 * Discards the invoice drafts of a deleted deal (DES-0011 V8). A deal with
 * another invoice cannot be deleted, see `Access\DealsWithInvoices`.
 */
class DiscardDraftsOfDeletedDeal
{
    public function __construct(private readonly DiscardInvoiceDraft $discardInvoiceDraft) {}

    public function handle(DealDeleted $event): void
    {
        $drafts = Invoice::query()->where('deal_id', $event->dealId)->where('status', InvoiceStatus::Draft)->orderBy('id')->get();

        foreach ($drafts as $draft) {
            try {
                $this->discardInvoiceDraft->handle(null, $draft);
            } catch (ValidationException) {
                // Discarded meanwhile; there is nothing left to do.
            }
        }
    }
}
