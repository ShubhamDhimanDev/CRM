<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Billing\Actions\RecordInvoiceRefunds;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Queries\MadeRefunds;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Notes a refund a gateway reports (DES-0011 V7, DES-0023) and tells the
 * people who confirm refunds, unless it was made in the CRM. When the money
 * comes back to the business after all, the same refund is marked as failed
 * and has to be confirmed again.
 *
 * A refund the CRM asked for is known by the gateway's id of it, or by the
 * CRM's own reference when the webhook is faster than the answer.
 */
class RecordRefund
{
    public function __construct(
        private readonly MadeRefunds $madeRefunds,
        private readonly RecordInvoiceRefunds $recordInvoiceRefunds,
        private readonly AlertAccountsOfRefund $alertAccountsOfRefund,
        private readonly PaymentTimeline $timeline,
    ) {}

    /**
     * @return bool False when the refunded payment is not in the CRM
     *
     * @throws UnexpectedValueException when the event misses what it needs
     */
    public function handle(GatewayEvent $event): bool
    {
        $payment = $event->paymentExternalId === null ? null : Payment::query()
            ->where('gateway', $event->gateway)
            ->where('external_id', $event->paymentExternalId)
            ->first();

        if ($payment === null) {
            return false;
        }

        $refund = DB::transaction(function () use ($event, $payment): PaymentRefund {
            // The invoice first, as everywhere (DES-0011 "Lock order").
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($payment->invoice_id);

            return $this->store($event, Payment::query()->lockForUpdate()->findOrFail($payment->id), $invoice);
        }, attempts: 3);

        // Asked again for a repeated event, in case the first time ended here; each alert goes out once.
        if ($refund->acknowledged_at === null) {
            $this->alertAccountsOfRefund->handle($refund);
        }

        return true;
    }

    private function store(GatewayEvent $event, Payment $payment, Invoice $invoice): PaymentRefund
    {
        if ($event->refundExternalId === null || $event->amount === null || $event->currency !== $payment->currency) {
            throw new UnexpectedValueException('The refund misses its id or amount, or has another currency than the payment.');
        }

        $failedAt = $event->type === GatewayEventType::RefundFailed ? $event->occurredAt->utc() : null;
        $refund = $this->known($event, $payment);
        $isNew = $refund === null;
        // The CRM gave up on it, but the gateway made it.
        $isBack = $refund !== null && $refund->external_id === null && $refund->failed_at !== null && $failedAt === null;
        $isFailedNow = $refund !== null && $refund->failed_at === null && $failedAt !== null;

        if ($refund === null) {
            $refund = PaymentRefund::query()->create([
                'payment_id' => $payment->id,
                'gateway' => $event->gateway,
                'external_id' => $event->refundExternalId,
                'amount' => $event->amount,
                'currency' => $payment->currency,
                'detected_at' => $event->occurredAt->utc(),
                'failed_at' => $failedAt,
            ]);
        } else {
            $refund->update([
                'external_id' => $event->refundExternalId,
                ...($isBack ? ['failed_at' => null, 'failure_reason' => null] : []),
                ...($isFailedNow ? ['failed_at' => $failedAt, 'acknowledged_by' => null, 'acknowledged_at' => null] : []),
            ]);
        }

        if ($isNew || $isBack || $isFailedNow) {
            $this->recordInvoiceRefunds->handle($invoice, $this->madeRefunds->on($invoice));
            $this->timeline->refunded($invoice, $refund);
        }

        return $refund;
    }

    private function known(GatewayEvent $event, Payment $payment): ?PaymentRefund
    {
        $refund = PaymentRefund::query()->where('gateway', $event->gateway)->where('external_id', $event->refundExternalId)->first();

        if ($refund !== null || $event->refundReference === null || ! ctype_digit($event->refundReference)) {
            return $refund;
        }

        $asked = PaymentRefund::query()
            ->whereKey((int) $event->refundReference)
            ->where('payment_id', $payment->id)
            ->where('gateway', $event->gateway)
            ->whereNull('external_id')
            ->first();

        return $asked !== null && $event->amount !== null && $asked->amount->equals($event->amount) ? $asked : null;
    }
}
