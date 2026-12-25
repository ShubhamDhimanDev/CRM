<?php

namespace App\Modules\Billing\Contracts;

use App\Modules\Billing\Models\Invoice;

/**
 * What the customer's page of an invoice shows about paying (DES-0011
 * "Payments: flows"). Payments implements it, because Billing knows neither
 * the payments nor the ways to pay.
 */
interface InvoicePaymentOptions
{
    /**
     * Customers read all of it: no ids, no staff, no references.
     *
     * @param  int|null  $checkoutId  The checkout the customer says to come back from; it proves nothing and may belong to another invoice
     * @return array{
     *     received: list<array{date: string, method: string, amount: string}>,
     *     refunds: list<array{date: string, amount: string}>,
     *     isRefunded: bool,
     *     processing: string|null,
     *     checkout: array{state: string, amount: string}|null,
     *     options: list<array{gateway: string, label: string, minimum: string, maximum: string, minimumText: string, maximumText: string, allowsPart: bool}>,
     * }|null Null when payments are switched off
     */
    public function forCustomer(Invoice $invoice, ?int $checkoutId): ?array;
}
