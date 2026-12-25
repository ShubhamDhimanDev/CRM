<?php

namespace App\Modules\Payments\Queries;

use App\Modules\Payments\Contracts\PaymentGateway;
use Illuminate\Contracts\Container\Container;

/**
 * The payment gateways adapters were registered for (DES-0004 I1).
 */
class PaymentGateways
{
    public function __construct(private readonly Container $container) {}

    /**
     * Those a customer can pay with now.
     *
     * @return list<PaymentGateway>
     */
    public function available(): array
    {
        return array_values(array_filter($this->all(), fn (PaymentGateway $gateway): bool => $gateway->isAvailable()));
    }

    /**
     * Also one that is switched off or disconnected.
     */
    public function find(string $key): ?PaymentGateway
    {
        return array_find($this->all(), fn (PaymentGateway $gateway): bool => $gateway->key() === $key);
    }

    /**
     * @return list<PaymentGateway>
     */
    private function all(): array
    {
        $gateways = [];

        foreach ($this->container->tagged(PaymentGateway::class) as $gateway) {
            if ($gateway instanceof PaymentGateway) {
                $gateways[] = $gateway;
            }
        }

        return $gateways;
    }
}
