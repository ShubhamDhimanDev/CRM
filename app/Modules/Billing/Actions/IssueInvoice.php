<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceIssued;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceCopies;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Actions\NextNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Turns a draft into a numbered invoice (DES-0011 `IssueInvoice`, #44): it
 * keeps copies of seller, customer and terms, gets its dates, its number and
 * its link, and cannot be changed any more. The caller authorises `issue` on
 * the invoice.
 *
 * The number is taken last and given back when anything fails, so numbers
 * have no gaps. The PDF is made after that; when it fails the invoice stays
 * issued, and `StoreInvoicePdf` makes it the next time someone needs it.
 */
class IssueInvoice
{
    public function __construct(
        private readonly InvoiceCopies $copies,
        private readonly IssuePublicLink $issuePublicLink,
        private readonly NextNumber $nextNumber,
        private readonly StoreInvoicePdf $storeInvoicePdf,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @param  User|null  $actor  Null when the CRM issues it by itself, which a draft to review refuses
     *
     * @throws ValidationException keyed `invoice` or `lines`
     */
    public function handle(?User $actor, Invoice $invoice): Invoice
    {
        $issued = DB::transaction(function () use ($actor, $invoice): Invoice {
            // The deal first, so that it cannot be deleted while its invoice is issued.
            $deal = Deal::query()->lockForUpdate()->find($invoice->deal_id);
            $draft = Invoice::query()->with('lines')->lockForUpdate()->find($invoice->id);

            if ($deal === null || $draft?->status !== InvoiceStatus::Draft) {
                throw ValidationException::withMessages(['invoice' => __('Only a draft can be issued. This invoice is not a draft any more.')]);
            }

            $this->ensureComplete($draft, $actor);
            $this->issuePublicLink->handle($draft, Invoice::LINK_PURPOSE);

            $draft->fill([
                ...$this->copies->of($draft),
                'status' => InvoiceStatus::Issued,
                'needs_review' => false,
                'issued_at' => now(),
                'issued_by' => $actor?->id,
                'number' => $this->nextNumber->handle(Invoice::NUMBER_SEQUENCE),
            ])->save();

            $this->timeline->issued($draft, $actor);

            DB::afterCommit(fn () => InvoiceIssued::dispatch($draft->id, $actor?->id));

            return $draft;
        }, attempts: 3);

        try {
            $this->storeInvoicePdf->handle($issued);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $issued;
    }

    /**
     * @throws ValidationException
     */
    private function ensureComplete(Invoice $draft, ?User $actor): void
    {
        if ($draft->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('Add at least one line before you issue the invoice.')]);
        }

        if ($draft->total->isZero() || $draft->total->isNegative()) {
            throw ValidationException::withMessages(['invoice' => __('An invoice needs a total above zero.')]);
        }

        if ($actor === null && $draft->needs_review) {
            throw ValidationException::withMessages(['invoice' => __('Someone has to review this invoice before it is issued.')]);
        }
    }
}
