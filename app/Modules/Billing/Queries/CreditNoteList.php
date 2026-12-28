<?php

namespace App\Modules\Billing\Queries;

use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Illuminate\Database\Eloquent\Model;

/**
 * The `billing.credit_notes` list (DES-0023), newest first. It has the tax of
 * each credit note, so accounts can take it off the tax they report. Whoever
 * may see or export the invoices may do the same here.
 */
class CreditNoteList
{
    public const string KEY = 'billing.credit_notes';

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: CreditNote::class,
            viewPermission: Invoice::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('number', __('Number')),
                ListColumn::relation('invoice', __('Invoice'), ListFieldType::Text, 'invoice', 'number'),
                ListColumn::relation('contact', __('Contact'), ListFieldType::Text, 'contact', 'display_name'),
                new ListColumn(
                    key: 'status',
                    label: __('Status'),
                    type: ListFieldType::Select,
                    value: fn (Model $creditNote): ?array => $creditNote instanceof CreditNote
                        ? [['label' => __($creditNote->status->label()), 'value' => $creditNote->status->value]]
                        : null,
                ),
                ListColumn::attribute('reason', __('Reason'), sortable: false),
                ListColumn::attribute('net_total', __('Total without tax'), ListFieldType::Money),
                ListColumn::attribute('tax_total', __('Tax'), ListFieldType::Money),
                ListColumn::attribute('total', __('Total'), ListFieldType::Money),
                ListColumn::attribute('issue_date', __('Date'), ListFieldType::Date),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('sent_at', __('Sent'), ListFieldType::Date, nullable: true),
            ],
            filters: [
                ListFilters::text('number', __('Number'), 'number', [FilterOperator::Contains, FilterOperator::StartsWith]),
                ListFilters::options('status', __('Status'), 'status', array_map(
                    fn (CreditNoteStatus $status): array => ['value' => $status->value, 'label' => __($status->label())],
                    CreditNoteStatus::cases(),
                )),
                ListFilters::day('issue_date', __('Date'), 'issue_date'),
                ListFilters::money('total', __('Total'), 'total'),
                ListFilters::owner(),
                ListFilters::team(),
            ],
            defaultColumns: ['number', 'invoice', 'contact', 'status', 'reason', 'tax_total', 'total', 'issue_date'],
            defaultSort: new ListSort('created_at', 'desc'),
            exportPermission: Invoice::EXPORT_PERMISSION,
        );
    }
}
