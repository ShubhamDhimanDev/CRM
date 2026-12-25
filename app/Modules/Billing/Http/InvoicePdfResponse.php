<?php

namespace App\Modules\Billing\Http;

use App\Modules\Billing\Actions\StoreInvoicePdf;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoicePdf;
use App\Modules\Platform\Actions\RespondWithPdf;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the PDF of an invoice in the browser, for staff and for the
 * customer's link. The caller decided that the reader may see the invoice.
 */
class InvoicePdfResponse
{
    public function __construct(
        private readonly InvoicePdf $invoicePdf,
        private readonly StoreInvoicePdf $storeInvoicePdf,
        private readonly RespondWithPdf $respondWithPdf,
    ) {}

    /**
     * The PDF of an issued invoice, made now when it is missing.
     */
    public function issued(Invoice $invoice): Response
    {
        return $this->respondWithPdf->stored($this->storeInvoicePdf->handle($invoice), $this->invoicePdf->fileName($invoice));
    }

    /**
     * A draft as it would look if it were issued today; of an issued invoice
     * its PDF. A discarded one has none.
     */
    public function current(Invoice $invoice): Response
    {
        return match ($invoice->status) {
            InvoiceStatus::Draft => $this->respondWithPdf->made($this->invoicePdf->preview($invoice)),
            InvoiceStatus::Discarded => abort(404),
            default => $this->issued($invoice),
        };
    }
}
