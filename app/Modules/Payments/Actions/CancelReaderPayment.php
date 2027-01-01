<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Contracts\ReaderPaymentRefused;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\CardReaders;
use RuntimeException;

/**
 * Stops a payment on a card reader (DES-0040). When the customer was faster,
 * the payment is recorded instead.
 */
class CancelReaderPayment
{
    public function __construct(
        private readonly CardReaders $cardReaders,
        private readonly HandleGatewayEvent $handleGatewayEvent,
    ) {}

    /**
     * @return PaymentCheckout As it stands afterwards
     *
     * @throws ReaderPaymentRefused while it cannot be stopped
     * @throws RuntimeException when it is not known whether it was stopped
     */
    public function handle(PaymentCheckout $checkout): PaymentCheckout
    {
        if ($checkout->reader_id === null || ! in_array($checkout->status, [CheckoutStatus::Pending, CheckoutStatus::Open], true)) {
            return $checkout;
        }

        if ($checkout->status === CheckoutStatus::Pending && $checkout->expires_at?->isFuture() === true) {
            throw new ReaderPaymentRefused(__('The card reader is still starting. Try again in a moment.'));
        }

        if ($checkout->external_id === null) {
            // It never got as far as the reader.
            $this->expire($checkout);

            return $checkout->refresh();
        }

        $gateway = $this->cardReaders->find($checkout->gateway) ?? throw new RuntimeException("The gateway [{$checkout->gateway}] has no card readers.");

        if ($gateway->cancel($checkout->external_id, $checkout->reader_id)) {
            $this->expire($checkout);

            return $checkout->refresh();
        }

        $event = $gateway->result($checkout->external_id, $checkout->reader_id);

        if ($event !== null) {
            $this->handleGatewayEvent->handle($event);
        }

        return $checkout->refresh();
    }

    private function expire(PaymentCheckout $checkout): void
    {
        PaymentCheckout::query()
            ->whereKey($checkout->id)
            ->whereIn('status', [CheckoutStatus::Pending, CheckoutStatus::Open])
            ->update(['status' => CheckoutStatus::Expired]);
    }
}
