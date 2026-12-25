<?php

namespace App\Modules\Billing\Automation;

use App\Modules\Automation\Contracts\Action;
use App\Modules\Automation\Data\ActionContext;
use App\Modules\Billing\Actions\MarkInvoiceOverdue;
use App\Modules\Billing\BillingModule;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule step "mark the invoice overdue" (DES-0008 "Actions"). It is skipped
 * for an invoice that is settled or marked already.
 */
class MarkOverdueStep implements Action
{
    public function __construct(
        private readonly InvoiceStates $states,
        private readonly MarkInvoiceOverdue $markInvoiceOverdue,
    ) {}

    public function key(): string
    {
        return 'billing.mark_overdue';
    }

    public function label(): string
    {
        return __('Mark the invoice overdue');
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
        return $subject instanceof Invoice && $this->states->isUnpaid($subject) && $subject->overdue_at === null;
    }

    public function handle(Model $subject, array $params, ActionContext $context): void
    {
        if ($subject instanceof Invoice) {
            $this->markInvoiceOverdue->handle($subject);
        }
    }
}
