<?php

namespace App\Modules\Billing\Queries;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;

/**
 * What a company owes and may still owe (DES-0026), for the company page and
 * the deal page. The totals count every unpaid invoice issued to the company,
 * also those of colleagues, because a limit is only useful when everybody sees
 * the same amount. The invoices listed are only those the user may see.
 */
class CompanyCredit
{
    private const int LISTED = 10;

    public function __construct(
        private readonly Settings $settings,
        private readonly InvoiceStates $states,
    ) {}

    /**
     * @return array{dueDays: int, hasOwnDueDays: bool, creditLimit: string|null, outstanding: string, overdue: string, available: string|null, isOverLimit: bool}
     */
    public function totals(Company $company): array
    {
        $unpaid = Invoice::query()
            ->where('company_id', $company->id)
            ->whereIn('status', InvoiceStates::UNPAID)
            ->where('balance_due', '>', 0)
            ->get(['id', 'balance_due', 'overdue_at']);
        $outstanding = Money::zero();
        $overdue = Money::zero();

        foreach ($unpaid as $invoice) {
            $outstanding = $outstanding->plus($invoice->balance_due);

            if ($invoice->overdue_at !== null) {
                $overdue = $overdue->plus($invoice->balance_due);
            }
        }

        $limit = $company->credit_limit;
        $available = $limit?->minus($outstanding);
        $isOverLimit = $available !== null && $available->isNegative();

        return [
            'dueDays' => $company->payment_due_days ?? $this->settings->get(PaymentTermsSettings::class)->due_days,
            'hasOwnDueDays' => $company->payment_due_days !== null,
            'creditLimit' => $limit?->storageValue(),
            'outstanding' => $outstanding->storageValue(),
            'overdue' => $overdue->storageValue(),
            'available' => $isOverLimit ? Money::zero()->storageValue() : $available?->storageValue(),
            'isOverLimit' => $isOverLimit,
        ];
    }

    /**
     * The unpaid invoices of the company the user can see, first due first.
     *
     * @return array{invoices: list<array{id: int, number: string|null, status: string, statusLabel: string, balanceDue: string, currency: string, dueDate: string|null}>, total: int}
     */
    public function unpaidInvoices(Company $company, User $user): array
    {
        $query = Invoice::query()
            ->visibleTo($user, Invoice::VIEW_PERMISSION)
            ->where('company_id', $company->id)
            ->whereIn('status', InvoiceStates::UNPAID)
            ->where('balance_due', '>', 0);

        return [
            'total' => (clone $query)->count(),
            'invoices' => array_values($query->orderBy('due_date')->orderBy('id')->limit(self::LISTED)->get()->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'status' => $this->states->of($invoice)->value,
                'statusLabel' => $this->states->label($invoice),
                'balanceDue' => $invoice->balance_due->storageValue(),
                'currency' => $invoice->currency,
                'dueDate' => $invoice->due_date,
            ])->all()),
        ];
    }
}
