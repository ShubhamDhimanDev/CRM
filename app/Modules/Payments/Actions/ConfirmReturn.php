<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\PaymentGateways;
use RuntimeException;

/**
 * The customer is back from the payment page (DES-0011 "Payments: flows").
 * Some gateways take the money only now. Coming back proves nothing, so only
 * the gateway's own answer counts; with Stripe the webhook brings it.
 */
class ConfirmReturn
{
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly HandleGatewayEvent $handleGatewayEvent,
    ) {}

    /**
     * @return PaymentCheckout As it stands afterwards
     */
    public function handle(PaymentCheckout $checkout): PaymentCheckout
    {
        if ($checkout->status !== CheckoutStatus::Open || $checkout->external_id === null) {
            return $checkout;
        }

        try {
            $event = $this->gateways->find($checkout->gateway)?->handleReturn($checkout->external_id);
        } catch (RuntimeException $exception) {
            // The page asks again in a moment, and the webhook can still come.
            report($exception);

            return $checkout;
        }

        if ($event === null) {
            return $checkout;
        }

        $this->handleGatewayEvent->handle($event);

        return $checkout->refresh();
    }
}
