<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Queries\PermissionHolders;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

/**
 * Notes a refund that was made at the gateway and tells the people who
 * confirm refunds (DES-0011 V7, `payments.refund_detected`). It changes no
 * balance. When the money comes back to the business after all, the same
 * refund is marked as failed and has to be confirmed again.
 */
class RecordRefund
{
    /**
     * The notification type Payments registers.
     */
    public const string TYPE = 'payments.refund_detected';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly MoneyFormatter $moneyFormatter,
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

        $refund = DB::transaction(fn (): PaymentRefund => $this->store($event, Payment::query()->lockForUpdate()->findOrFail($payment->id)), attempts: 3);

        // Asked again for a repeated event, in case the first time ended here; each alert goes out once.
        if ($refund->acknowledged_at === null) {
            $this->alert($refund, $payment->invoice);
        }

        return true;
    }

    private function store(GatewayEvent $event, Payment $payment): PaymentRefund
    {
        if ($event->refundExternalId === null || $event->amount === null || $event->currency !== $payment->currency) {
            throw new UnexpectedValueException('The refund misses its id or amount, or has another currency than the payment.');
        }

        $hasFailed = $event->type === GatewayEventType::RefundFailed;
        $refund = PaymentRefund::query()->where('gateway', $event->gateway)->where('external_id', $event->refundExternalId)->first();

        if ($refund === null) {
            $refund = PaymentRefund::query()->create([
                'payment_id' => $payment->id,
                'gateway' => $event->gateway,
                'external_id' => $event->refundExternalId,
                'amount' => $event->amount,
                'currency' => $payment->currency,
                'detected_at' => $event->occurredAt->utc(),
                'failed_at' => $hasFailed ? $event->occurredAt->utc() : null,
            ]);
            $this->timeline->refunded($payment->invoice, $refund);
        } elseif ($hasFailed && $refund->failed_at === null) {
            $refund->update(['failed_at' => $event->occurredAt->utc(), 'acknowledged_by' => null, 'acknowledged_at' => null]);
            $this->timeline->refunded($payment->invoice, $refund);
        }

        return $refund;
    }

    private function alert(PaymentRefund $refund, Invoice $invoice): void
    {
        $values = ['amount' => $this->moneyFormatter->format($refund->amount), 'number' => $invoice->number];
        $hasFailed = $refund->failed_at !== null;

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(PaymentRefund::ACKNOWLEDGE_PERMISSION),
            new NotificationData(
                title: $hasFailed
                    ? __('Refund for invoice :number failed', $values)
                    : __('Refund for invoice :number', $values),
                body: $hasFailed
                    ? __('The refund of :amount did not reach the customer. Look at it at the payment provider.', $values)
                    : __(':amount was given back at the payment provider. The balance of the invoice did not change. Confirm that you have seen it.', $values),
                url: route('invoices.show', $invoice, absolute: false),
                subject: $invoice,
            ),
            "refund:{$refund->id}".($hasFailed ? ':failed' : ''),
        );
    }
}
