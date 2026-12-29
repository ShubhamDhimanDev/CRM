<?php

namespace App\Modules\Contacts\Queries;

use App\Modules\Contacts\Models\Company;
use App\Modules\Platform\Data\Lists\ListColumn;
use App\Modules\Platform\Data\Lists\ListDefinition;
use App\Modules\Platform\Data\Lists\ListFilters;
use App\Modules\Platform\Data\Lists\ListSort;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;

/**
 * The `contacts.companies` list (DES-0026), by name. Custom field and tag
 * columns and filters are added by the list registry.
 */
class CompanyList
{
    public const string KEY = 'contacts.companies';

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            key: self::KEY,
            model: Company::class,
            viewPermission: Company::VIEW_PERMISSION,
            columns: [
                ListColumn::attribute('name', __('Name')),
                ListColumn::attribute('business_number', __('Business number'), sortable: false),
                ListColumn::attribute('email', __('Email'), nullable: true),
                ListColumn::attribute('phone', __('Phone'), sortable: false),
                ListColumn::attribute('locality', __('Locality'), nullable: true),
                ListColumn::attribute('payment_due_days', __('Pays after (days)'), ListFieldType::Number, nullable: true),
                ListColumn::attribute('credit_limit', __('Credit limit'), ListFieldType::Money, nullable: true),
                ListColumn::attribute('is_on_hold', __('On hold'), ListFieldType::Boolean),
                ListColumn::relation('owner', __('Owner'), ListFieldType::User, 'owner'),
                ListColumn::relation('team', __('Team'), ListFieldType::Team, 'team'),
                ListColumn::attribute('created_at', __('Created'), ListFieldType::Date),
            ],
            filters: [
                ListFilters::text('name', __('Name'), 'name', [FilterOperator::Contains, FilterOperator::StartsWith]),
                ListFilters::text('business_number', __('Business number'), 'business_number', [FilterOperator::Contains, FilterOperator::Empty, FilterOperator::NotEmpty]),
                ListFilters::text('locality', __('Locality'), 'locality', [FilterOperator::Contains, FilterOperator::Equals, FilterOperator::Empty]),
                ListFilters::boolean('is_on_hold', __('On hold'), 'is_on_hold'),
                ListFilters::money('credit_limit', __('Credit limit'), 'credit_limit', nullable: true),
                ListFilters::owner(),
                ListFilters::team(),
                ListFilters::date('created_at', __('Created'), 'created_at'),
            ],
            defaultColumns: ['name', 'phone', 'locality', 'credit_limit', 'is_on_hold', 'owner'],
            defaultSort: new ListSort('name', 'asc'),
            searchProvider: CompanySearch::class,
        );
    }
}
