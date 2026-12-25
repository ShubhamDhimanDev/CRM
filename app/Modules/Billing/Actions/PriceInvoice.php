<?php

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Data\InvoiceContent;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Catalogue\Actions\PriceDocument;
use App\Modules\Catalogue\Data\KeptDocumentLine;
use App\Modules\Catalogue\Data\PricedDocument;
use App\Modules\Platform\Data\Currency;
use Illuminate\Validation\ValidationException;

/**
 * Checks the lines of an invoice draft and works out its totals with the
 * invoice's own tax setup (DES-0009 M7). `SaveInvoiceDraft` stores the
 * result, the preview only shows it. It writes nothing.
 */
class PriceInvoice
{
    public function __construct(private readonly PriceDocument $priceDocument) {}

    /**
     * @param  bool  $isPreview  While someone types: a line may still lack its description
     *
     * @throws ValidationException keyed `lines.<index>.<column>`, `lines` or `discount_value`
     */
    public function handle(Invoice $invoice, InvoiceContent $content, bool $isPreview = false): PricedDocument
    {
        $kept = InvoiceLine::query()->where('invoice_id', $invoice->id)->get()->keyBy('id')
            ->map(fn (InvoiceLine $line): KeptDocumentLine => new KeptDocumentLine($line->catalogue_item_id, $line->cost_price, $line->tax_rate_key))
            ->all();

        return $this->priceDocument->handle($content->lines, $kept, $invoice->prices_include_tax, $invoice->tax_rounding, Currency::of($invoice->currency), $content->discount, $isPreview);
    }
}
