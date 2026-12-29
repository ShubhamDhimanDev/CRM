<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Enums\InvoiceState;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The `billing.invoices` list (DES-0011 "Lists and exports"), newest first;
 * `ListQuery` limits it to the invoices the user may see. Discarded drafts
 * are never in it. It has no cost, so an export has none either.
 */
class InvoiceList
{
    public const string KEY = 'billing.invoices';

    public function __construct(private readonly InvoiceStates $states) {}

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Invoice::class,
            viewPermission: Invoice::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('number', __('Number'), nullable: true),
                ListColumn::relation('deal', __('Deal'), ListFieldType::Text, 'deal', 'title'),
                ListColumn::relation('contact', __('Contact'), ListFieldType::Text, 'contact', 'display_name'),
                ListColumn::relation('company', __('Company'), ListFieldType::Text, 'company'),
                new ListColumn(
                    key: 'status',
                    label: __('Status'),
                    type: ListFieldType::Select,
                    value: fn (Model $invoice): ?array => $invoice instanceof Invoice ? $this->status($invoice) : null,
                ),
                ListColumn::attribute('needs_review', __('Needs review'), ListFieldType::Boolean),
                ListColumn::attribute('net_total', __('Total without tax'), ListFieldType::Money),
                ListColumn::attribute('tax_total', __('Tax'), ListFieldType::Money),
                ListColumn::attribute('total', __('Total'), ListFieldType::Money),
                ListColumn::attribute('amount_paid', __('Paid'), ListFieldType::Money),
                ListColumn::attribute('credited_total', __('Credited'), ListFieldType::Money),
                ListColumn::attribute('refunded_total', __('Refunded'), ListFieldType::Money),
                ListColumn::attribute('balance_due', __('Balance due'), ListFieldType::Money),
                ListColumn::attribute('issue_date', __('Invoice date'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('due_date', __('Due date'), ListFieldType::Date, nullable: true),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('sent_at', __('Sent'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('viewed_at', __('Viewed'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('paid_at', __('Paid on'), ListFieldType::Date, nullable: true),
            ],
            filters: [
                ListFilters::text('number', __('Number'), 'number', [FilterOperator::Contains, FilterOperator::StartsWith]),
                $this->statusFilter(),
                ListFilters::boolean('needs_review', __('Needs review'), 'needs_review'),
                ListFilters::day('due_date', __('Due date'), 'due_date'),
                ListFilters::day('issue_date', __('Invoice date'), 'issue_date'),
                ListFilters::money('total', __('Total'), 'total'),
                ListFilters::money('balance_due', __('Balance due'), 'balance_due'),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
                ListFilters::date('paid_at', __('Paid on'), 'paid_at'),
            ],
            defaultColumns: ['number', 'deal', 'contact', 'status', 'total', 'balance_due', 'issue_date', 'due_date', 'owner'],
            defaultSort: new ListSort('created_at', 'desc'),
            scope: fn (Builder $query): Builder => $query->where($query->qualifyColumn('status'), '!=', InvoiceStatus::Discarded),
            searchProvider: InvoiceSearch::class,
            exportPermission: Invoice::EXPORT_PERMISSION,
        );
    }

    /**
     * The state, and that a draft waits for someone to check it.
     *
     * @return non-empty-list<array{label: string, value: string}>
     */
    private function status(Invoice $invoice): array
    {
        $state = ['label' => $this->states->label($invoice), 'value' => $this->states->of($invoice)->value];

        return $invoice->needs_review ? [$state, ['label' => __('Needs review'), 'value' => 'needs_review']] : [$state];
    }

    private function statusFilter(): ListFilter
    {
        $states = array_values(array_filter(InvoiceState::cases(), fn (InvoiceState $state): bool => $state !== InvoiceState::Discarded));

        return new ListFilter(
            key: 'status',
            label: __('Status'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value) use ($states): Builder {
                $chosen = array_values(array_filter($states, fn (InvoiceState $state): bool => in_array($state->value, (array) $value, true)));

                if ($chosen === [] || count($chosen) !== count(array_unique((array) $value))) {
                    throw new InvalidArgumentException('Choose statuses from the list.');
                }

                return $this->states->constrain($query, $chosen);
            },
            options: array_map(
                fn (InvoiceState $state): array => ['value' => $state->value, 'label' => __($state->label())],
                array_reverse($states),
            ),
        );
    }
}
