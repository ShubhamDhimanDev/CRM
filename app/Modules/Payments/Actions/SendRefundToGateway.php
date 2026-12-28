<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Contracts\RefundRefused;
use App\Modules\Payments\Contracts\RefundsPayments;
use App\Modules\Payments\Data\RefundRequest;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Payments\Queries\PaymentGateways;
use App\Modules\Platform\Data\Currency;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Asks the gateway for a refund that `RefundPayment` saved (DES-0023), and
 * notes what became of it. Only a pending refund is asked for. Do not call it
 * inside a transaction.
 */
class SendRefundToGateway
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly FailRefund $failRefund,
    ) {}

    /**
     * While the person who asked for it waits. Without an answer it stays
     * pending.
     */
    public function now(PaymentRefund $refund): PaymentRefund
    {
        try {
            return $this->send($refund, userIsWaiting: true);
        } catch (RuntimeException $exception) {
            report($exception);

            return $refund->refresh();
        }
    }

    /**
     * From the queue. Nobody waits, so a refusal goes out as an alert.
     *
     * @throws RuntimeException when it is still not known whether it was made
     */
    public function again(PaymentRefund $refund): PaymentRefund
    {
        return $this->send($refund, userIsWaiting: false);
    }

    private function send(PaymentRefund $refund, bool $userIsWaiting): PaymentRefund
    {
        $refund->refresh();

        if (! $refund->isPending()) {
            return $refund;
        }

        $gateway = $this->gateways->find((string) $refund->gateway);

        if (! $gateway instanceof RefundsPayments) {
            throw new RuntimeException("The gateway [{$refund->gateway}] cannot refund.");
        }

        try {
            $externalId = $gateway->refund(new RefundRequest(
                paymentExternalId: (string) $refund->payment->external_id,
                amount: $refund->amount,
                currency: Currency::of($refund->currency),
                reference: (string) $refund->id,
                idempotencyKey: (string) $refund->idempotency_key,
                userIsWaiting: $userIsWaiting,
            ));
        } catch (RefundRefused $refusal) {
            return $userIsWaiting
                ? $this->failRefund->handle($refund, $refusal->getMessage())
                : $this->failRefund->handle($refund, $refusal->getMessage().' '.__('Look at the payment provider before you try again.'), tellAccounts: true);
        }

        return DB::transaction(function () use ($refund, $externalId): PaymentRefund {
            Invoice::query()->lockForUpdate()->findOrFail($refund->payment->invoice_id);
            $refund = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            // The webhook can have come first, and can already say that it failed.
            if ($refund->external_id === null) {
                $refund->update(['external_id' => $externalId]);
            }

            return $refund;
        }, attempts: 3);
    }
}
