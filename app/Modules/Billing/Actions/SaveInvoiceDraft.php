<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Data\InvoiceContent;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Catalogue\Actions\SaveDocumentLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Stores the note, discount and lines of an invoice draft with the totals of
 * the calculator (DES-0011 "Billing Actions"). Lines left out are removed. A
 * user who saves it has looked at it, so it no longer needs a review. The
 * caller authorises `update` on the invoice.
 */
class SaveInvoiceDraft
{
    public const int NOTES_MAX = 5000;

    public function __construct(
        private readonly PriceInvoice $priceInvoice,
        private readonly SaveDocumentLines $saveDocumentLines,
    ) {}

    /**
     * @throws ValidationException keyed `invoice`, `notes`, `discount_value`, `lines` or `lines.<index>.<column>`
     */
    public function handle(?User $actor, Invoice $invoice, InvoiceContent $content): Invoice
    {
        $notes = trim((string) $content->notes) === '' ? null : trim((string) $content->notes);
        Validator::make(['notes' => $notes], ['notes' => ['nullable', 'string', 'max:'.self::NOTES_MAX]])->validate();

        return DB::transaction(function () use ($actor, $invoice, $content, $notes): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== InvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => __('Only a draft can be changed.')]);
            }

            $priced = $this->priceInvoice->handle($invoice, $content);
            $linesChanged = $this->saveDocumentLines->handle($invoice->lines(), $priced->lines, ['invoice' => __('Someone else changed this invoice meanwhile. Reload the page before you go on.')]);

            $invoice->fill([
                'notes' => $notes,
                'needs_review' => $actor === null && $invoice->needs_review,
                'discount_type' => $content->discount?->type,
                'discount_value' => $content->discount?->value,
                'subtotal' => $priced->totals->subtotal,
                'discount_total' => $priced->totals->discountTotal,
                'net_total' => $priced->totals->netTotal,
                'tax_total' => $priced->totals->taxTotal,
                'total' => $priced->totals->total,
                'balance_due' => $priced->totals->total->minus($invoice->amount_paid),
            ]);

            if ($invoice->isDirty()) {
                $invoice->save();
            } elseif ($linesChanged) {
                $invoice->touch();
            }

            return $invoice;
        });
    }
}
