<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Events\InvoiceViewed;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Notes that the customer opened the invoice (DES-0011 V5): only the first
 * time counts, the link itself counts the others. Never called for staff.
 */
class RecordInvoiceView
{
    public function __construct(private readonly InvoiceTimeline $timeline) {}

    public function handle(Invoice $invoice): void
    {
        if ($invoice->viewed_at !== null) {
            return;
        }

        DB::transaction(function () use ($invoice): void {
            // Two first views at once wait here, and the second finds the time of the first.
            $unseen = Invoice::query()->whereNull('viewed_at')->lockForUpdate()->find($invoice->id);

            if ($unseen === null) {
                return;
            }

            $unseen->update(['viewed_at' => now()]);
            $this->timeline->viewed($unseen);

            DB::afterCommit(fn () => InvoiceViewed::dispatch($unseen->id));
        });
    }
}
