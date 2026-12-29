<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Communications\Queries\MarketingConsent;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer has not unsubscribed" (DES-0025). False
 * for a record without a contact.
 */
class MarketingAllowed implements Condition
{
    public function __construct(
        private readonly ContactReachability $reachability,
        private readonly MarketingConsent $consent,
    ) {}

    public function key(): string
    {
        return 'communications.marketing_allowed';
    }

    public function label(): string
    {
        return __('The customer has not unsubscribed');
    }

    public function module(): string
    {
        return CommunicationsModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        $contact = $this->reachability->contactOf($subject);

        return $contact !== null && $this->consent->allows($contact);
    }
}
