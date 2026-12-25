<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoicePdf;
use App\Modules\Platform\Actions\StoreDocument;
use LogicException;

/**
 * Makes sure an issued invoice has its PDF (DES-0011 `IssueInvoice`): keeps
 * the stored one, else makes it from the values the invoice was issued with.
 * So a PDF that failed when issuing is made again the next time someone needs
 * it. Do not call it inside a transaction.
 */
class StoreInvoicePdf
{
    public function __construct(
        private readonly InvoicePdf $invoicePdf,
        private readonly StoreDocument $storeDocument,
    ) {}

    /**
     * @return string The path on the private disk
     *
     * @throws LogicException for a draft
     */
    public function handle(Invoice $invoice): string
    {
        if ($invoice->number === null) {
            throw new LogicException("The invoice [{$invoice->id}] was not issued.");
        }

        $path = $this->invoicePdf->storedPath($invoice);

        if ($path === null) {
            $path = $this->storeDocument->handle($this->invoicePdf->issued($invoice->loadMissing('lines')));
            $invoice->update(['pdf_path' => $path]);
        }

        return $path;
    }
}
