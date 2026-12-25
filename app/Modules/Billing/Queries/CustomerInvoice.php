<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Contracts\InvoicePaymentOptions;
use App\Modules\Billing\Documents\InvoiceDocument;
use App\Modules\Billing\Enums\InvoiceState;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Queries\DocumentFormatter;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Arr;

/**
 * An issued invoice as its customer sees it online (DES-0011): what the PDF
 * prints, written the same way, and what is still due. Name every key here,
 * so that nothing internal slips in: no costs, no ids, no staff.
 */
class CustomerInvoice
{
    /**
     * What the page shows of the PDF's content.
     */
    private const array DOCUMENT_KEYS = ['dates', 'details', 'lines', 'totals', 'taxes', 'pricesIncludeTax', 'notes', 'terms', 'bankDetails', 'invoiceFooter'];

    /**
     * @param  InvoicePaymentOptions|null  $payments  Null when no module offers payments
     */
    public function __construct(
        private readonly InvoiceDocument $document,
        private readonly DocumentFormatter $formatter,
        private readonly MoneyFormatter $money,
        private readonly InvoiceStates $states,
        private readonly ?InvoicePaymentOptions $payments = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Invoice $invoice): array
    {
        $invoice->loadMissing('lines');
        $isOverpaid = $invoice->balance_due->isNegative();

        return [
            'number' => $invoice->number,
            'title' => $invoice->title,
            'customerName' => $this->formatter->addressee($invoice->customer ?? [])[0] ?? null,
            'currency' => $invoice->currency,
            'isPaid' => $invoice->status === InvoiceStatus::Paid,
            'isOverdue' => $this->states->of($invoice) === InvoiceState::Overdue,
            'dueDate' => $this->formatter->day($invoice->due_date),
            'amountPaid' => $invoice->amount_paid->isZero() ? null : $this->money->format($invoice->amount_paid),
            'balanceDue' => $this->money->format($isOverpaid ? Money::zero() : $invoice->balance_due),
            'overpaid' => $isOverpaid ? $this->money->format(Money::zero()->minus($invoice->balance_due)) : null,
            ...Arr::only($this->document->data($invoice)->view, self::DOCUMENT_KEYS),
        ];
    }

    /**
     * What was paid and how the rest can be paid online.
     *
     * @param  int|null  $checkoutId  The checkout the customer says to come back from
     * @return array<string, mixed>|null
     */
    public function payments(Invoice $invoice, ?int $checkoutId): ?array
    {
        return $this->payments?->forCustomer($invoice, $checkoutId);
    }
}
