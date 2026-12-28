<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\CreditedLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a credit note made by mistake (DES-0023). It keeps its number, and
 * the customer owes the amount again. Reminders that were cancelled are not
 * planned again. Once the money was given back the credit note has to stay.
 * The caller authorises `void` on the credit note.
 */
class VoidCreditNote
{
    public const int REASON_MAX = 255;

    public function __construct(
        private readonly CreditedLines $creditedLines,
        private readonly UpdateInvoiceBalance $updateInvoiceBalance,
        private readonly InvoiceTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `credit_note` or `reason`
     */
    public function handle(?User $actor, CreditNote $creditNote, string $reason): CreditNote
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]])->validate();

        return DB::transaction(function () use ($actor, $creditNote, $reason): CreditNote {
            // The invoice first, as everywhere (DES-0011 "Lock order").
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($creditNote->invoice_id);
            $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);

            if ($creditNote->status === CreditNoteStatus::Void) {
                throw ValidationException::withMessages(['credit_note' => __('This credit note is already void.')]);
            }

            $creditNote->fill([
                'status' => CreditNoteStatus::Void,
                'voided_at' => now(),
                'voided_by' => $actor?->id,
                'void_reason' => $reason,
            ])->save();

            $uncreditedBefore = $invoice->uncreditedRefunds();
            $invoice->credited_total = $this->creditedLines->totalOf($invoice);

            if ($invoice->uncreditedRefunds()->compare($uncreditedBefore) > 0) {
                throw ValidationException::withMessages(['credit_note' => __('The customer already got money back for this credit note, so it has to stay.')]);
            }

            $this->updateInvoiceBalance->handle($invoice, $invoice->amount_paid);
            $this->timeline->creditNoteVoided($invoice, $creditNote, $actor);

            return $creditNote;
        }, attempts: 3);
    }
}
