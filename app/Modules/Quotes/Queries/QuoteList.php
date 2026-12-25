<?php

namespace App\Modules\Quotes\Queries;

use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use App\Modules\Quotes\Enums\QuoteState;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The `quotes.quotes` list (DES-0009 "Quotes"), newest first; `ListQuery`
 * limits it to the quotes the user may see. It has no cost or margin, so an
 * export has none either.
 */
class QuoteList
{
    public const string KEY = 'quotes.quotes';

    public function __construct(private readonly QuoteStates $states) {}

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Quote::class,
            viewPermission: Quote::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('number', __('Number')),
                ListColumn::attribute('title', __('Title'), sortable: false),
                ListColumn::relation('deal', __('Deal'), ListFieldType::Text, 'deal', 'title'),
                ListColumn::relation('contact', __('Contact'), ListFieldType::Text, 'contact', 'display_name'),
                new ListColumn(
                    key: 'status',
                    label: __('Status'),
                    type: ListFieldType::Select,
                    value: fn (Model $quote): ?array => $quote instanceof Quote ? $this->stateCell($this->states->of($quote)) : null,
                ),
                ListColumn::attribute('net_total', __('Total without tax'), ListFieldType::Money),
                ListColumn::attribute('total', __('Total'), ListFieldType::Money),
                ListColumn::attribute('issue_date', __('Issued'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('valid_until', __('Valid until'), ListFieldType::Date, nullable: true),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
                ListColumn::attribute('sent_at', __('Sent'), ListFieldType::Date, nullable: true),
                ListColumn::attribute('accepted_at', __('Accepted'), ListFieldType::Date, nullable: true),
            ],
            filters: [
                ListFilters::text('number', __('Number'), 'number', [FilterOperator::Contains, FilterOperator::StartsWith]),
                $this->statusFilter(),
                ListFilters::money('total', __('Total'), 'total'),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
                ListFilters::date('sent_at', __('Sent'), 'sent_at'),
                ListFilters::date('accepted_at', __('Accepted'), 'accepted_at'),
            ],
            defaultColumns: ['number', 'deal', 'contact', 'status', 'total', 'valid_until', 'owner', 'created_at'],
            defaultSort: new ListSort('created_at', 'desc'),
            searchProvider: QuoteSearch::class,
            exportPermission: Quote::VIEW_PERMISSION,
        );
    }

    /**
     * The state as a label; `value` lets the list page mark expired quotes.
     *
     * @return list<array{label: string, value: string}>
     */
    private function stateCell(QuoteState $state): array
    {
        return [['label' => __($state->label()), 'value' => $state->value]];
    }

    private function statusFilter(): ListFilter
    {
        return new ListFilter(
            key: 'status',
            label: __('Status'),
            type: ListFieldType::Select,
            operators: [FilterOperator::IsAnyOf],
            apply: function (Builder $query, FilterOperator $operator, string|array|null $value): Builder {
                $states = [];

                foreach ((array) $value as $state) {
                    $states[] = QuoteState::tryFrom($state) ?? throw new InvalidArgumentException('Choose statuses from the list.');
                }

                if ($states === []) {
                    throw new InvalidArgumentException('Choose statuses from the list.');
                }

                return $this->states->constrain($query, $states);
            },
            options: array_map(
                fn (QuoteState $state): array => ['value' => $state->value, 'label' => __($state->label())],
                QuoteState::cases(),
            ),
        );
    }
}
