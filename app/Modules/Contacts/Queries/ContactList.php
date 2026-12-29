<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Illuminate\Database\Eloquent\Builder;

/**
 * The `contacts.contacts` list (DES-0007 "Lists, record types and
 * exports"): newest first, with name, email, phone, locality, owner and
 * created columns and filters. Custom field and tag columns and filters are
 * added by the list registry; other modules may contribute more.
 */
class ContactList
{
    public const string KEY = 'contacts.contacts';

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Contact::class,
            viewPermission: Contact::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('display_name', __('Name')),
                ListColumn::relation('company', __('Company'), ListFieldType::Text, 'company'),
                ListColumn::attribute('email', __('Email'), nullable: true),
                ListColumn::attribute('phone', __('Phone'), sortable: false),
                ListColumn::attribute('locality', __('Locality'), nullable: true),
                ListColumn::attribute('postcode', __('Postcode'), sortable: false),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
            ],
            filters: [
                ListFilters::text('name', __('Name'), 'display_name', [FilterOperator::Contains, FilterOperator::StartsWith]),
                $this->companyFilter(),
                ListFilters::text('email', __('Email'), 'email_normalized', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                ListFilters::text('phone', __('Phone'), 'phone', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                ListFilters::text('locality', __('Locality'), 'locality', [FilterOperator::Contains, FilterOperator::Equals, FilterOperator::Empty]),
                ListFilters::text('postcode', __('Postcode'), 'postcode', [FilterOperator::Equals, FilterOperator::StartsWith, FilterOperator::Empty]),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
            ],
            defaultColumns: ['display_name', 'company', 'email', 'phone', 'owner', 'created_at'],
            defaultSort: new ListSort('created_at', 'desc'),
            searchProvider: ContactSearch::class,
            exportPermission: 'contacts.contact.export',
        );
    }

    private function companyFilter(): ListFilter
    {
        $byName = ListFilters::text('company', __('Company'), 'name', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]);

        return new ListFilter(
            key: $byName->key,
            label: $byName->label,
            type: $byName->type,
            operators: $byName->operators,
            apply: fn (Builder $query, FilterOperator $operator, string|array|null $value): Builder => match ($operator) {
                FilterOperator::Empty => $query->whereNull($query->qualifyColumn('company_id')),
                FilterOperator::NotEmpty => $query->whereNotNull($query->qualifyColumn('company_id')),
                default => $query->whereHas('company', fn (Builder $company) => ($byName->apply)($company, $operator, $value)),
            },
        );
    }
}
