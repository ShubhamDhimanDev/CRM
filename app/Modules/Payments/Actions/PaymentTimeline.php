<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\MoneyFormatter;

/**
 * The entries Payments writes on the timeline of the deal. A payment itself
 * is written by Billing. Call them inside the transaction that makes the
 * change.
 */
class PaymentTimeline
{
    public const string FAILED = 'payments.online_payment_failed';

    public const string REFUNDED = 'payments.refund_detected';

    public function __construct(
        private readonly RecordTimelineEntry $recordTimelineEntry,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function failed(Invoice $invoice, PaymentCheckout $checkout): void
    {
        $this->record($invoice, self::FAILED, __('Online payment of :amount for invoice :number failed', [
            'amount' => $this->moneyFormatter->format($checkout->amount),
            'number' => $invoice->number,
        ]));
    }

    public function refunded(Invoice $invoice, PaymentRefund $refund): void
    {
        $values = ['amount' => $this->moneyFormatter->format($refund->amount), 'number' => $invoice->number];

        $this->record($invoice, self::REFUNDED, $refund->failed_at === null
            ? __(':amount for invoice :number refunded at the payment provider', $values)
            : __('Refund of :amount for invoice :number failed at the payment provider', $values));
    }

    private function record(Invoice $invoice, string $type, string $summary): void
    {
        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $invoice,
            summary: $summary,
            context: $invoice->deal,
            contactId: $invoice->contact_id,
            properties: ['invoice_id' => $invoice->id, 'number' => $invoice->number],
        ));
    }
}
