<?php

namespace App\Modules\Billing\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Billing\Data\ReceivedPayment;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Money;

/**
 * The entries Billing writes on the timeline of the deal (DES-0011
 * "Timeline"). Call them inside the transaction that makes the change.
 */
class InvoiceTimeline
{
    public const string CREATED = 'billing.invoice_created';

    public const string DISCARDED = 'billing.invoice_discarded';

    public const string ISSUED = 'billing.invoice_issued';

    public const string SENT = 'billing.invoice_sent';

    public const string VIEWED = 'billing.invoice_viewed';

    public const string OVERDUE = 'billing.invoice_overdue';

    public const string VOIDED = 'billing.invoice_voided';

    public const string PAYMENT_RECEIVED = 'billing.payment_recorded';

    public const string PAYMENT_REVERSED = 'billing.payment_reversed';

    public const string PAID = 'billing.invoice_paid';

    public const string CREDITED = 'billing.credit_note_issued';

    public const string CREDIT_NOTE_SENT = 'billing.credit_note_sent';

    public const string CREDIT_NOTE_VOIDED = 'billing.credit_note_voided';

    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function created(Invoice $invoice, ?User $actor): Activity
    {
        return $this->recordDraft($invoice, self::CREATED, __('Invoice draft over :total created', ['total' => $this->moneyFormatter->format($invoice->total)]), $actor);
    }

    public function discarded(Invoice $invoice, ?User $actor): Activity
    {
        return $this->recordDraft($invoice, self::DISCARDED, __('Invoice draft over :total discarded', ['total' => $this->moneyFormatter->format($invoice->total)]), $actor);
    }

    public function issued(Invoice $invoice, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::ISSUED, __('Invoice :number over :total issued', ['number' => $invoice->number, 'total' => $this->moneyFormatter->format($invoice->total)]), $actor);
    }

    public function sent(Invoice $invoice, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::SENT, __('Invoice :number sent', ['number' => $invoice->number]), $actor);
    }

    public function viewed(Invoice $invoice): Activity
    {
        return $this->record($invoice, $invoice, self::VIEWED, __('Invoice :number opened by the customer', ['number' => $invoice->number]), null);
    }

    public function overdue(Invoice $invoice): Activity
    {
        return $this->record($invoice, $invoice, self::OVERDUE, __('Invoice :number is overdue, :amount is still to be paid', ['number' => $invoice->number, 'amount' => $this->moneyFormatter->format($invoice->balance_due)]), null);
    }

    public function voided(Invoice $invoice, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::VOIDED, __('Invoice :number voided: :reason', ['number' => $invoice->number, 'reason' => (string) $invoice->void_reason]), $actor);
    }

    public function paymentReceived(Invoice $invoice, ReceivedPayment $payment, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::PAYMENT_RECEIVED, __(':amount received for invoice :number (:method)', [
            'amount' => $this->moneyFormatter->format($payment->amount),
            'number' => $invoice->number,
            'method' => $payment->method,
        ]), $actor);
    }

    public function paymentReversed(Invoice $invoice, Money $amount, string $reason, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::PAYMENT_REVERSED, __('Payment of :amount for invoice :number undone: :reason', [
            'amount' => $this->moneyFormatter->format($amount),
            'number' => $invoice->number,
            'reason' => $reason,
        ]), $actor);
    }

    public function paid(Invoice $invoice, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::PAID, __('Invoice :number paid in full', ['number' => $invoice->number]), $actor);
    }

    /**
     * The entries of a credit note are about its invoice, whose page shows it.
     */
    public function credited(Invoice $invoice, CreditNote $creditNote, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::CREDITED, __(':amount credited on invoice :number with :credit_note: :reason', [
            'amount' => $this->moneyFormatter->format($creditNote->total),
            'number' => $invoice->number,
            'credit_note' => $creditNote->number,
            'reason' => $creditNote->reason,
        ]), $actor);
    }

    public function creditNoteSent(Invoice $invoice, CreditNote $creditNote, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::CREDIT_NOTE_SENT, __('Credit note :number sent', ['number' => $creditNote->number]), $actor);
    }

    public function creditNoteVoided(Invoice $invoice, CreditNote $creditNote, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice, self::CREDIT_NOTE_VOIDED, __('Credit note :number voided: :reason', ['number' => $creditNote->number, 'reason' => (string) $creditNote->void_reason]), $actor);
    }

    /**
     * About the deal, because a draft can be deleted.
     */
    private function recordDraft(Invoice $invoice, string $type, string $summary, ?User $actor): Activity
    {
        return $this->record($invoice, $invoice->deal, $type, $summary, $actor);
    }

    private function record(Invoice $invoice, Invoice|Deal $subject, string $type, string $summary, ?User $actor): Activity
    {
        return $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $subject,
            summary: $summary,
            context: $invoice->deal,
            contactId: $invoice->contact_id,
            actor: $actor,
            properties: ['invoice_id' => $invoice->id, 'number' => $invoice->number, 'total' => $invoice->total->storageValue()],
        ));
    }
}
