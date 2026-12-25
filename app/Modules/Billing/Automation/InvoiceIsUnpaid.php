<?php

namespace App\Modules\Billing\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the invoice still waits for money" (DES-0008
 * "Conditions"): issued, not void and not paid in full.
 */
class InvoiceIsUnpaid implements Condition
{
    public function __construct(private readonly InvoiceStates $states) {}

    public function key(): string
    {
        return 'billing.invoice_is_unpaid';
    }

    public function label(): string
    {
        return __('The invoice is still unpaid');
    }

    public function module(): string
    {
        return BillingModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Invoice && $this->states->isUnpaid($subject);
    }
}
