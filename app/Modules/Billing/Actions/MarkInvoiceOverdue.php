<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Events\InvoiceOverdue;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use Illuminate\Support\Facades\DB;

/**
 * Notes that an invoice was not paid in time (DES-0011 V5, "Overdue
 * detection"). Only the first time counts, and an invoice that was paid or
 * voided meanwhile is left alone.
 */
class MarkInvoiceOverdue
{
    public function __construct(
        private readonly InvoiceStates $states,
        private readonly InvoiceTimeline $timeline,
    ) {}

    public function handle(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            // A payment that is being recorded has the lock, so its result counts here.
            $unpaid = Invoice::query()->whereNull('overdue_at')->lockForUpdate()->find($invoice->id);

            if ($unpaid === null || ! $this->states->isUnpaid($unpaid)) {
                return;
            }

            $unpaid->update(['overdue_at' => now()]);
            $this->timeline->overdue($unpaid);

            DB::afterCommit(fn () => InvoiceOverdue::dispatch($unpaid->id));
        });
    }
}
