<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Data\RefundRequest;
use RuntimeException;

/**
 * A `PaymentGateway` that can give money back when the CRM asks (DES-0023).
 * One that cannot is refunded at the provider, whose webhook tells the CRM.
 */
interface RefundsPayments
{
    /**
     * Gives a payment back, in whole or in part, the way it was paid. Asking
     * again with the same key makes no second refund.
     *
     * @return string The provider's id of the refund, as its webhook reports it
     *
     * @throws RefundRefused when the provider surely did not make the refund
     * @throws RuntimeException when it is not known whether it did; ask again later with the same key
     */
    public function refund(RefundRequest $request): string;
}
