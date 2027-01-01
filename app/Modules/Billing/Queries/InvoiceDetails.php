<?php

namespace App\Modules\Billing\Queries;

use App\Models\User;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Catalogue\Data\DocumentTaxTotal;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Communications\Queries\LastMessageAbout;
use App\Modules\Contacts\Models\Company;

/**
 * An invoice as the browser gets it, for the invoice page and the draft
 * form. The key `costPrice` of a line exists only for a user who may see
 * cost prices. The caller authorises viewing.
 */
class InvoiceDetails
{
    public function __construct(
        private readonly InvoiceStates $states,
        private readonly LastMessageAbout $lastMessageAbout,
        private readonly CreditNotesOfInvoice $creditNotes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Invoice $invoice, User $user): array
    {
        $invoice->loadMissing(['deal:id,title,owner_id,team_id,deleted_at', 'contact', 'quote:id,number,owner_id,team_id', 'owner:id,name', 'team:id,name', 'creator:id,name', 'issuer:id,name', 'voider:id,name', 'lines']);
        // A draft goes to the company the contact works for when it is issued.
        $company = $invoice->status === InvoiceStatus::Draft ? Company::ofContact($invoice->contact_id) : $invoice->company;
        $seesCost = $user->can(CatalogueItem::VIEW_COST_PERMISSION);

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $this->states->of($invoice)->value,
            'statusLabel' => $this->states->label($invoice),
            'needsReview' => $invoice->needs_review,
            'deal' => [
                'id' => $invoice->deal->id,
                'title' => $invoice->deal->title,
                'canView' => ! $invoice->deal->trashed() && $user->can('view', $invoice->deal),
            ],
            'contact' => [
                'id' => $invoice->contact->id,
                'displayName' => $invoice->contact->display_name,
                'email' => $invoice->contact->email,
                'canView' => ! $invoice->contact->trashed() && $user->can('view', $invoice->contact),
            ],
            'company' => $company === null ? null : [
                'id' => $company->id,
                'name' => $company->name,
                'canView' => ! $company->trashed() && $user->can('view', $company),
            ],
            'quote' => $invoice->quote === null ? null : [
                'id' => $invoice->quote->id,
                'number' => $invoice->quote->number,
                'canView' => $user->can('view', $invoice->quote),
            ],
            'owner' => $invoice->owner?->name,
            'team' => $invoice->team?->name,
            'currency' => $invoice->currency,
            'pricesIncludeTax' => $invoice->prices_include_tax,
            'notes' => $invoice->notes,
            'discountType' => $invoice->discount_type?->value,
            'discountValue' => $invoice->discount_value,
            'issueDate' => $invoice->issue_date,
            'dueDate' => $invoice->due_date,
            'createdAt' => $invoice->created_at?->toIso8601String(),
            'createdBy' => $invoice->creator?->name,
            'isAutomatic' => $invoice->origin !== null,
            'issuedBy' => $invoice->issuer?->name,
            'sentAt' => $invoice->sent_at?->toIso8601String(),
            'viewedAt' => $invoice->viewed_at?->toIso8601String(),
            'paidAt' => $invoice->paid_at?->toIso8601String(),
            'voidedAt' => $invoice->voided_at?->toIso8601String(),
            'voidedBy' => $invoice->voider?->name,
            'voidReason' => $invoice->void_reason,
            'email' => $this->email($invoice),
            'hasPdf' => $invoice->status !== InvoiceStatus::Discarded,
            'lines' => array_values($invoice->lines->map(fn (InvoiceLine $line): array => $this->line($line, $seesCost))->all()),
            'totals' => [
                'subtotal' => $invoice->subtotal->storageValue(),
                'discountTotal' => $invoice->discount_total->storageValue(),
                'netTotal' => $invoice->net_total->storageValue(),
                'taxTotal' => $invoice->tax_total->storageValue(),
                'total' => $invoice->total->storageValue(),
                'taxes' => array_map(fn (DocumentTaxTotal $tax): array => $tax->toArray(), DocumentTaxTotal::ofLines($invoice->lines->map(fn (InvoiceLine $line): PrintableLine => $line->printable()))),
            ],
            'amountPaid' => $invoice->amount_paid->storageValue(),
            'creditedTotal' => $invoice->credited_total->storageValue(),
            'refundedTotal' => $invoice->refunded_total->storageValue(),
            'uncreditedRefunds' => $invoice->uncreditedRefunds()->storageValue(),
            'balanceDue' => $invoice->balance_due->storageValue(),
            'creditNotes' => $this->creditNotes->of($invoice, $user),
        ];
    }

    /**
     * What became of the last email with the invoice.
     *
     * @return array{status: string, address: string|null, error: string|null, deliveredAt: string|null, createdAt: string|null}|null
     */
    private function email(Invoice $invoice): ?array
    {
        $message = $invoice->number === null ? null : $this->lastMessageAbout->find($invoice, SendInvoice::TEMPLATE);

        return $message === null ? null : [
            'status' => $message->status->value,
            'address' => $message->to_address,
            'error' => $message->error,
            'deliveredAt' => $message->delivered_at?->toIso8601String(),
            'createdAt' => $message->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(InvoiceLine $line, bool $seesCost): array
    {
        return [
            'id' => $line->id,
            'catalogueItemId' => $line->catalogue_item_id,
            'sku' => $line->sku,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit' => $line->unit,
            'unitPrice' => $line->unit_price->storageValue(),
            ...($seesCost ? ['costPrice' => $line->cost_price?->storageValue()] : []),
            'discountType' => $line->discount_type?->value,
            'discountValue' => $line->discount_value,
            'taxRateKey' => $line->tax_rate_key,
            'taxName' => $line->tax_name,
            'taxPercent' => $line->tax_percent,
            'subtotal' => $line->subtotal->storageValue(),
            'discount' => $line->discount->storageValue(),
            'net' => $line->net->storageValue(),
            'tax' => $line->tax->storageValue(),
            'total' => $line->total->storageValue(),
        ];
    }
}
