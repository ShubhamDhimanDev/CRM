<?php

namespace App\Modules\Billing\Access;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Contacts\Contracts\ContactErasureParticipant;
use App\Modules\Contacts\Data\ErasedRecords;
use App\Modules\Contacts\Data\RecordLink;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Platform\Data\RecordIds;
use Illuminate\Database\Eloquent\Builder;

/**
 * Deletes the invoice drafts of an erased contact (DES-0013). Issued
 * invoices, also void ones, and credit notes are tax records and stay with name, address,
 * lines and PDF; only the customer's link stops working. The empty row of an
 * automatic draft stays, so that the deal does not get a second one.
 */
class InvoicesOfErasedContact implements ContactErasureParticipant
{
    private const array NOT_ISSUED = [InvoiceStatus::Draft, InvoiceStatus::Discarded];

    public function __construct(private readonly RevokePublicLinks $revokePublicLinks) {}

    public function label(): string
    {
        return __('Invoice drafts');
    }

    public function count(Contact $contact): int
    {
        return $this->invoicesOf($contact)->where('status', InvoiceStatus::Draft)->count();
    }

    public function refusals(Contact $contact): array
    {
        return array_values($this->invoicesOf($contact)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Sent, InvoiceStatus::PartiallyPaid])
            ->orderBy('id')
            ->get()
            ->map(fn (Invoice $invoice): RecordLink => new RecordLink(
                __('An invoice is not paid yet. Record the payment or void it.'),
                $invoice,
                $invoice->number,
                route('invoices.show', $invoice, absolute: false),
            ))
            ->all());
    }

    public function kept(Contact $contact): array
    {
        return array_values($this->invoicesOf($contact)
            ->whereNotIn('status', self::NOT_ISSUED)
            ->orderBy('id')
            ->get()
            ->map(fn (Invoice $invoice): RecordLink => new RecordLink(
                __('Invoice'),
                $invoice,
                $invoice->number,
                route('invoices.show', $invoice, absolute: false),
            ))
            ->all());
    }

    public function erase(Contact $contact): ErasedRecords
    {
        $invoices = $this->invoicesOf($contact)->lockForUpdate()->get(['id', 'status', 'origin']);
        $drafts = [];
        $manualDrafts = [];
        $issued = [];

        foreach ($invoices as $invoice) {
            $this->revokePublicLinks->handle($invoice);

            if (! in_array($invoice->status, self::NOT_ISSUED, true)) {
                $issued[] = $invoice->id;

                continue;
            }

            $drafts[] = $invoice->id;

            if ($invoice->origin === null) {
                $manualDrafts[] = $invoice->id;
            }
        }

        InvoiceLine::query()->whereIn('invoice_id', $drafts)->toBase()->delete();
        Invoice::query()->whereKey($manualDrafts)->toBase()->delete();
        Invoice::query()->whereKey(array_values(array_diff($drafts, $manualDrafts)))->toBase()->update([
            'status' => InvoiceStatus::Discarded->value,
            'needs_review' => false,
            ...array_fill_keys(['title', 'notes', 'customer', 'pdf_path', 'discount_type', 'discount_value'], null),
            ...array_fill_keys(['subtotal', 'discount_total', 'net_total', 'tax_total', 'total', 'balance_due'], 0),
            'updated_at' => now(),
        ]);

        return new ErasedRecords(
            erased: (new RecordIds)->add(Invoice::ALIAS, $drafts),
            kept: (new RecordIds)
                ->add(Invoice::ALIAS, $issued)
                ->add(CreditNote::ALIAS, array_values(CreditNote::query()->where('contact_id', $contact->id)->pluck('id')->all())),
        );
    }

    /**
     * @return Builder<Invoice>
     */
    private function invoicesOf(Contact $contact): Builder
    {
        return Invoice::query()->where('contact_id', $contact->id);
    }
}
