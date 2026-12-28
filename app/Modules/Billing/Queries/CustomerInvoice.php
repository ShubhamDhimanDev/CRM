<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Contracts\InvoicePaymentOptions;
use App\Modules\Billing\Documents\InvoiceDocument;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Enums\InvoiceState;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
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
     * @param  string  $token  Of the link the customer opened, for the PDFs of credit notes
     * @return array<string, mixed>
     */
    public function handle(Invoice $invoice, string $token): array
    {
        $invoice->loadMissing('lines');
        $refundDue = $invoice->refundDue();

        return [
            'number' => $invoice->number,
            'title' => $invoice->title,
            'customerName' => $this->formatter->addressee($invoice->customer ?? [])[0] ?? null,
            'currency' => $invoice->currency,
            'isPaid' => $invoice->status === InvoiceStatus::Paid,
            'isCredited' => $invoice->status === InvoiceStatus::Credited,
            'isOverdue' => $this->states->of($invoice) === InvoiceState::Overdue,
            'dueDate' => $this->formatter->day($invoice->due_date),
            'amountPaid' => $invoice->amount_paid->isZero() ? null : $this->money->format($invoice->amount_paid),
            'credited' => $invoice->credited_total->isZero() ? null : $this->money->format($invoice->credited_total),
            'refunded' => $invoice->refunded_total->isZero() ? null : $this->money->format($invoice->refunded_total),
            'creditNotes' => $this->creditNotes($invoice, $token),
            'balanceDue' => $this->money->format($refundDue->isZero() ? $invoice->balance_due : Money::zero()),
            'refundDue' => $refundDue->isZero() ? null : $this->money->format($refundDue),
            ...Arr::only($this->document->data($invoice)->view, self::DOCUMENT_KEYS),
        ];
    }

    /**
     * @return list<array{number: string, title: string, date: string|null, total: string, pdfUrl: string}>
     */
    private function creditNotes(Invoice $invoice, string $token): array
    {
        return array_values($invoice->creditNotes()->where('status', CreditNoteStatus::Issued)->get()->map(fn (CreditNote $creditNote): array => [
            'number' => $creditNote->number,
            'title' => $creditNote->title,
            'date' => $this->formatter->day($creditNote->issue_date),
            'total' => $this->money->format($creditNote->total),
            'pdfUrl' => route('credit-notes.public.pdf', [$token, $creditNote], absolute: false),
        ])->all());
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
