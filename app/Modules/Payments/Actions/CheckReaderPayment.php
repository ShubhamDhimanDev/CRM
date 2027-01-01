<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\CardReaders;
use RuntimeException;

/**
 * Asks the provider what became of a payment on a card reader (DES-0040),
 * so it is recorded also when the webhook is late or missing.
 *
 * A card that was declined leaves a payment that could still be paid. It is
 * stopped before it counts as failed, so the next try cannot charge twice.
 */
class CheckReaderPayment
{
    public function __construct(
        private readonly CardReaders $cardReaders,
        private readonly HandleGatewayEvent $handleGatewayEvent,
    ) {}

    /**
     * @return PaymentCheckout As it stands afterwards
     *
     * @throws RuntimeException when the provider gives no clear answer
     */
    public function handle(PaymentCheckout $checkout): PaymentCheckout
    {
        if ($checkout->status !== CheckoutStatus::Open || $checkout->external_id === null || $checkout->reader_id === null) {
            return $checkout;
        }

        $gateway = $this->cardReaders->find($checkout->gateway) ?? throw new RuntimeException("The gateway [{$checkout->gateway}] has no card readers.");
        $event = $gateway->result($checkout->external_id, $checkout->reader_id);

        if ($event?->type === GatewayEventType::PaymentFailed && ! $gateway->cancel($checkout->external_id, $checkout->reader_id)) {
            // The reader lost its connection, but the bank had said yes.
            $event = $gateway->result($checkout->external_id, $checkout->reader_id);
        }

        if ($event !== null) {
            $this->handleGatewayEvent->handle($event);
        }

        return $checkout->refresh();
    }
}
