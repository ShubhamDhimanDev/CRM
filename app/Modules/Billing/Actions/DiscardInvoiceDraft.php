<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Throws an invoice draft away (DES-0011 V6, V12). One the CRM made by itself
 * stays as an empty, hidden `discarded` row, so that it never makes a second
 * one for the deal; one written by hand is deleted. `RecordsAudit` records
 * either. The caller authorises `update` on the invoice.
 */
class DiscardInvoiceDraft
{
    public function __construct(private readonly InvoiceTimeline $timeline) {}

    /**
     * @throws ValidationException keyed `invoice`
     */
    public function handle(?User $actor, Invoice $invoice): void
    {
        DB::transaction(function () use ($actor, $invoice): void {
            $invoice = Invoice::query()->lockForUpdate()->find($invoice->id);

            if ($invoice?->status !== InvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => __('Only a draft can be discarded.')]);
            }

            $this->timeline->discarded($invoice, $actor);
            $invoice->lines()->delete();

            if ($invoice->origin === null) {
                $invoice->delete();

                return;
            }

            $invoice->fill([
                'status' => InvoiceStatus::Discarded,
                'needs_review' => false,
                'discount_type' => null,
                'discount_value' => null,
                ...array_fill_keys(['subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'balance_due'], Money::zero()),
            ])->save();
        });
    }
}
