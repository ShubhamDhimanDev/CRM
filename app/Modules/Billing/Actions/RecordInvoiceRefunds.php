<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;

/**
 * What the refunds of an invoice mean for its balance (DES-0023). Payments
 * calls it whenever a refund is made or fails, with the invoice locked and
 * inside its transaction, because Billing does not know the refunds.
 */
class RecordInvoiceRefunds
{
    public function __construct(private readonly UpdateInvoiceBalance $updateInvoiceBalance) {}

    /**
     * @param  Money  $refunded  The sum of every refund that counts
     */
    public function handle(Invoice $invoice, Money $refunded): Invoice
    {
        return DB::transaction(function () use ($invoice, $refunded): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $invoice->refunded_total = $refunded;
            $this->updateInvoiceBalance->handle($invoice, $invoice->amount_paid);

            return $invoice;
        });
    }
}
