<?php

namespace App\Modules\Accounting\Data;

/**
 * What the settings page offers from the accounting system.
 *
 * @phpstan-type Choice array{value: string, label: string}
 */
final readonly class AccountingChoices
{
    /**
     * @param  list<Choice>  $salesAccounts  Where income goes
     * @param  list<Choice>  $paymentAccounts  Where money arrives
     * @param  list<array{value: string, label: string, percent: string}>  $taxRates  Those for sales
     */
    public function __construct(
        public array $salesAccounts,
        public array $paymentAccounts,
        public array $taxRates,
    ) {}
}
