<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\CheckoutRequest;
use App\Modules\Payments\Data\CheckoutSession;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use RuntimeException;

/**
 * A provider whose own page takes a customer's payment, such as Stripe
 * (DES-0011 V9). Integrations supplies the adapters and tags them with this
 * contract; `Queries\PaymentGateways` finds them.
 *
 * What the provider reports by webhook, the adapter's webhook handler turns
 * into a `Data\GatewayEvent` for `Actions\HandleGatewayEvent`. Only that
 * records a payment.
 */
interface PaymentGateway
{
    /**
     * The provider's key, for example `stripe`; stored with its payments.
     */
    public function key(): string;

    public function label(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    public function supportsPartial(): bool;

    /**
     * The smallest amount the provider takes.
     */
    public function minimumAmount(Currency $currency): Money;

    /**
     * Every amount must be a multiple of this, because a provider can be
     * coarser than the currency.
     */
    public function amountStep(Currency $currency): Money;

    /**
     * Prepares the provider's payment page. The customer waits.
     *
     * @throws CheckoutNotStarted
     */
    public function startCheckout(CheckoutRequest $request): CheckoutSession;

    /**
     * Called when the customer comes back, for a provider that takes the
     * money only then; again every few seconds until the checkout has ended. Null when there is nothing to do, or when the webhook
     * reports the payment.
     *
     * @throws RuntimeException when the provider cannot be asked now
     */
    public function handleReturn(string $checkoutExternalId): ?GatewayEvent;

    /**
     * Stops a payment page, so nobody can pay on it any more.
     *
     * @return bool False when it is too late, because the customer has already completed it
     *
     * @throws RuntimeException when it is not known whether it was stopped; try again later
     */
    public function expireCheckout(string $checkoutExternalId): bool;
}
