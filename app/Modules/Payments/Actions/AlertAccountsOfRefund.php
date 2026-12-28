<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Queries\PermissionHolders;

/**
 * Tells the people who confirm refunds about one that was made at the
 * gateway, or that failed (DES-0011 V7, `payments.refund_detected`). Each
 * alert goes out once.
 */
class AlertAccountsOfRefund
{
    /**
     * The notification type Payments registers.
     */
    public const string TYPE = 'payments.refund_detected';

    public function __construct(
        private readonly NotifyUsers $notifyUsers,
        private readonly PermissionHolders $permissionHolders,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    public function handle(PaymentRefund $refund): void
    {
        $invoice = $refund->payment->invoice()->firstOrFail();
        $values = ['amount' => $this->moneyFormatter->format($refund->amount), 'number' => $invoice->number];
        $hasFailed = $refund->failed_at !== null;

        $this->notifyUsers->handle(
            self::TYPE,
            $this->permissionHolders->activeUsersWith(PaymentRefund::ACKNOWLEDGE_PERMISSION),
            new NotificationData(
                title: $hasFailed
                    ? __('Refund for invoice :number failed', $values)
                    : __('Refund for invoice :number', $values),
                body: match (true) {
                    $hasFailed => __('The refund of :amount did not reach the customer. Look at it at the payment provider.', $values),
                    $invoice->uncreditedRefunds()->isZero() => __(':amount was given back at the payment provider. Confirm that you have seen it.', $values),
                    default => __(':amount was given back at the payment provider, but the invoice has no credit note for it. Issue one if the customer does not have to pay again.', $values),
                },
                url: route('invoices.show', $invoice, absolute: false),
                subject: $invoice,
            ),
            "refund:{$refund->id}".($hasFailed ? ':failed' : ''),
        );
    }
}
