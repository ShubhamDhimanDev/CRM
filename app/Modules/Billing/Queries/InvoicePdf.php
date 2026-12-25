<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Documents\InvoiceDocument;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Actions\RenderDocument;
use App\Modules\Platform\Actions\StoreDocument;
use App\Modules\Platform\Data\RenderedDocument;
use Illuminate\Support\Facades\Storage;

/**
 * The PDF of an invoice (DES-0009 "PDF documents"). It stores nothing, see
 * `Actions\StoreInvoicePdf`. Do not call it inside a transaction, and
 * authorise reading the invoice first.
 */
class InvoicePdf
{
    public function __construct(
        private readonly RenderDocument $renderDocument,
        private readonly InvoiceCopies $copies,
    ) {}

    /**
     * How the draft would look if it were issued today, marked as a draft.
     */
    public function preview(Invoice $draft): RenderedDocument
    {
        // On a copy, so that nobody saves these values by accident.
        return $this->renderDocument->handle(InvoiceDocument::KEY, (clone $draft)->fill($this->copies->of($draft)));
    }

    /**
     * An issued invoice, from the values it was issued with.
     */
    public function issued(Invoice $invoice): RenderedDocument
    {
        return $this->renderDocument->handle(InvoiceDocument::KEY, $invoice);
    }

    /**
     * Where the PDF of an issued invoice is kept, or null when it has none or
     * the file is gone.
     */
    public function storedPath(Invoice $invoice): ?string
    {
        return $invoice->pdf_path !== null && Storage::disk(StoreDocument::DISK)->exists($invoice->pdf_path) ? $invoice->pdf_path : null;
    }

    /**
     * The file name customers and staff see.
     */
    public function fileName(Invoice $invoice): string
    {
        return (new RenderedDocument(InvoiceDocument::KEY, $invoice->id, $invoice->title ?? __('Invoice'), $invoice->number, ''))->fileName();
    }
}
