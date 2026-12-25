<?php

namespace App\Modules\Billing\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Billing\Actions\AlertInvoiceOverdue;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule step "tell accounts that the invoice is overdue" (DES-0008
 * "Actions"). It is skipped for an invoice that is settled.
 */
class AlertAccountsOverdueStep implements Action
{
    public function __construct(
        private readonly InvoiceStates $states,
        private readonly AlertInvoiceOverdue $alertInvoiceOverdue,
    ) {}

    public function key(): string
    {
        return 'billing.alert_accounts_overdue';
    }

    public function label(): string
    {
        return __('Tell accounts that the invoice is overdue');
    }

    public function module(): string
    {
        return BillingModule::key();
    }

    public function subjectTypes(): array
    {
        return [Invoice::ALIAS];
    }

    public function paramRules(): array
    {
        return [];
    }

    public function paramFields(array $params): array
    {
        return [];
    }

    public function guard(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Invoice && $this->states->isUnpaid($subject);
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        if ($subject instanceof Invoice) {
            $this->alertInvoiceOverdue->handle($subject, $context->idempotencyKey);
        }
    }
}
