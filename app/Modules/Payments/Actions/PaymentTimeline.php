<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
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

    /**
     * A refund that was made, or that did not work out after all.
     */
    public function refunded(Invoice $invoice, PaymentRefund $refund, ?User $actor = null): void
    {
        $values = [
            'amount' => $this->moneyFormatter->format($refund->amount),
            'number' => $invoice->number,
            'method' => $refund->method?->label(),
            'reason' => $refund->failure_reason,
        ];
        $hasFailed = $refund->failed_at !== null;

        $this->record($invoice, self::REFUNDED, match (true) {
            $refund->method !== null => $hasFailed
                ? __('Refund of :amount for invoice :number undone: :reason', $values)
                : __(':amount for invoice :number refunded (:method)', $values),
            $hasFailed => __('Refund of :amount for invoice :number failed at the payment provider', $values),
            default => __(':amount for invoice :number refunded at the payment provider', $values),
        }, $actor);
    }

    private function record(Invoice $invoice, string $type, string $summary, ?User $actor = null): void
    {
        $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $invoice,
            summary: $summary,
            context: $invoice->deal,
            contactId: $invoice->contact_id,
            actor: $actor,
            properties: ['invoice_id' => $invoice->id, 'number' => $invoice->number],
        ));
    }
}
