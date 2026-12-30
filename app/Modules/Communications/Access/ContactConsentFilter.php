<?php

namespace App\Modules\Communications\Access;

use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Queries\MarketingConsent;
use App\Modules\Platform\Data\Lists\ListContribution;
use App\Modules\Platform\Data\Lists\ListFilter;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Enums\ListFieldType;
use Illuminate\Database\Eloquent\Builder;

/**
 * The filter "Agreed to marketing emails" of the contacts list (DES-0033).
 */
class ContactConsentFilter
{
    public function __construct(private readonly MarketingConsent $consent) {}

    public function contribution(): ListContribution
    {
        return new ListContribution(CommunicationsModule::key(), filters: [
            new ListFilter(
                key: 'communications.marketing_consent',
                label: __('Agreed to marketing emails'),
                type: ListFieldType::Boolean,
                operators: [FilterOperator::IsTrue, FilterOperator::IsFalse],
                apply: fn (Builder $query, FilterOperator $operator): Builder => $this->consent->constrain($query, $operator === FilterOperator::IsTrue),
            ),
        ]);
    }
}
