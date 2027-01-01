<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Events\PaymentFailed;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Takes over what a payment gateway reports (DES-0011 "Payments: flows",
 * V10, V13). The only place that records an online payment.
 *
 * Gateways repeat events and send them in any order, so every event can be
 * handled again: a payment is known by the gateway's id of it and stored
 * once, under the lock of its invoice. Payments on a card reader come here
 * too, from its webhook or from asking the provider (DES-0040).
 */
class HandleGatewayEvent
{
    public function __construct(
        private readonly ApplyPayment $applyPayment,
        private readonly RecordRefund $recordRefund,
        private readonly PaymentTimeline $timeline,
    ) {}

    /**
     * @return bool False when it is about something the CRM did not start; the client may use the same account elsewhere
     *
     * @throws UnexpectedValueException when the event misses what it needs
     */
    public function handle(GatewayEvent $event): bool
    {
        return match ($event->type) {
            GatewayEventType::RefundDetected, GatewayEventType::RefundFailed => $this->recordRefund->handle($event),
            default => $this->handleCheckout($event),
        };
    }

    private function handleCheckout(GatewayEvent $event): bool
    {
        $checkout = $event->checkoutExternalId === null ? null : PaymentCheckout::query()
            ->where('gateway', $event->gateway)
            ->where('external_id', $event->checkoutExternalId)
            ->first();

        if ($checkout === null) {
            return false;
        }

        DB::transaction(function () use ($event, $checkout): void {
            // The invoice first, as everywhere (DES-0011 "Lock order").
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($checkout->invoice_id);
            $checkout = PaymentCheckout::query()->lockForUpdate()->findOrFail($checkout->id);

            match ($event->type) {
                GatewayEventType::PaymentSucceeded => $this->recordPayment($event, $checkout, $invoice),
                GatewayEventType::PaymentPending => $this->markProcessing($checkout),
                GatewayEventType::PaymentFailed => $this->recordFailure($event, $checkout, $invoice),
                default => $this->close($checkout, CheckoutStatus::Expired),
            };
        }, attempts: 3);

        return true;
    }

    /**
     * What was really paid counts, also on a checkout that was stopped or an
     * invoice that is void by now: the money is there.
     */
    private function recordPayment(GatewayEvent $event, PaymentCheckout $checkout, Invoice $invoice): void
    {
        if ($event->paymentExternalId === null || $event->amount === null || $event->currency !== $invoice->currency) {
            throw new UnexpectedValueException('The payment misses its id or amount, or has another currency than the invoice.');
        }

        $isRecorded = Payment::query()
            ->where('gateway', $event->gateway)
            ->where('external_id', $event->paymentExternalId)
            ->lockForUpdate()
            ->exists();

        if ($isRecorded) {
            return;
        }

        $payment = Payment::query()->create([
            'invoice_id' => $invoice->id,
            'checkout_id' => $checkout->id,
            'method' => $checkout->reader_id === null ? PaymentMethod::Online : PaymentMethod::CardTerminal,
            'gateway' => $event->gateway,
            'external_id' => $event->paymentExternalId,
            'amount' => $event->amount,
            'currency' => $invoice->currency,
            'status' => PaymentStatus::Succeeded,
            'paid_at' => $event->occurredAt->utc(),
            'recorded_by' => $checkout->started_by,
        ]);

        $checkout->update(['status' => CheckoutStatus::Completed]);
        $this->applyPayment->handle($payment, $invoice, $checkout->starter);
    }

    /**
     * Its amount no longer counts as due online, so nobody pays it twice.
     */
    private function markProcessing(PaymentCheckout $checkout): void
    {
        if (in_array($checkout->status, [CheckoutStatus::Pending, CheckoutStatus::Open], true)) {
            $checkout->update(['status' => CheckoutStatus::Processing]);
        }
    }

    private function recordFailure(GatewayEvent $event, PaymentCheckout $checkout, Invoice $invoice): void
    {
        // Whoever stands at the reader sees it and tries again, so the timeline does not need it.
        if ($checkout->reader_id !== null) {
            $checkout->failure_reason = $event->failureReason;
            $this->close($checkout, CheckoutStatus::Failed);

            return;
        }

        if ($this->close($checkout, CheckoutStatus::Failed)) {
            $this->timeline->failed($invoice, $checkout);
            DB::afterCommit(fn () => PaymentFailed::dispatch($checkout->id));
        }
    }

    /**
     * @return bool False when the checkout has ended already, so a late event changes nothing
     */
    private function close(PaymentCheckout $checkout, CheckoutStatus $status): bool
    {
        if (! in_array($checkout->status, [CheckoutStatus::Pending, CheckoutStatus::Open, CheckoutStatus::Processing], true)) {
            return false;
        }

        return $checkout->update(['status' => $status]);
    }
}
