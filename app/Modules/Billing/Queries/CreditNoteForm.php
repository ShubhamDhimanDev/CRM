<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Platform\Data\Money;

/**
 * What the form of a new credit note shows of the invoice (DES-0023): per
 * line what was charged and what is left to credit. The caller authorises.
 */
class CreditNoteForm
{
    public function __construct(private readonly CreditedLines $creditedLines) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Invoice $invoice): array
    {
        $credited = $this->creditedLines->of($invoice);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'customerName' => $invoice->contact->display_name,
            'currency' => $invoice->currency,
            'total' => $invoice->total->storageValue(),
            'amountPaid' => $invoice->amount_paid->storageValue(),
            'creditedTotal' => $invoice->credited_total->storageValue(),
            'balanceDue' => $invoice->balance_due->storageValue(),
            'lines' => array_values($invoice->lines->map(fn (InvoiceLine $line): array => [
                'id' => $line->id,
                'sku' => $line->sku,
                'description' => $line->description,
                'taxName' => $line->tax_name,
                'taxPercent' => $line->tax_percent,
                'total' => $line->total->storageValue(),
                'left' => $line->total->minus($credited[$line->id]['total'] ?? Money::zero())->storageValue(),
            ])->all()),
        ];
    }
}
