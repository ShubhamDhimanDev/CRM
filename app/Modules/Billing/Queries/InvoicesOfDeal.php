<?php

namespace App\Modules\Billing\Queries;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Models\Deal;

/**
 * The invoices of a deal the user can see, for the panel on the deal page.
 */
class InvoicesOfDeal
{
    private const int LISTED = 20;

    public function __construct(private readonly InvoiceStates $states) {}

    /**
     * @return array{dealId: int, invoices: list<array{id: int, number: string|null, status: string, statusLabel: string, needsReview: bool, total: string, balanceDue: string, currency: string, dueDate: string|null, canEdit: bool}>, total: int, canCreate: bool}
     */
    public function handle(Deal $deal, User $user): array
    {
        $query = Invoice::query()
            ->visibleTo($user, Invoice::VIEW_PERMISSION)
            ->where('invoices.deal_id', $deal->id)
            ->where('invoices.status', '!=', InvoiceStatus::Discarded);

        return [
            'dealId' => $deal->id,
            'total' => (clone $query)->count(),
            'invoices' => array_values($query
                ->orderByDesc('invoices.id')
                ->limit(self::LISTED)
                ->get()
                ->map(fn (Invoice $invoice): array => [
                    'id' => $invoice->id,
                    'number' => $invoice->number,
                    'status' => $this->states->of($invoice)->value,
                    'statusLabel' => $this->states->label($invoice),
                    'needsReview' => $invoice->needs_review,
                    'total' => $invoice->total->storageValue(),
                    'balanceDue' => $invoice->balance_due->storageValue(),
                    'currency' => $invoice->currency,
                    'dueDate' => $invoice->due_date,
                    'canEdit' => $invoice->status === InvoiceStatus::Draft && $user->can('update', $invoice),
                ])
                ->all()),
            'canCreate' => $user->can(Invoice::CREATE_PERMISSION),
        ];
    }
}
