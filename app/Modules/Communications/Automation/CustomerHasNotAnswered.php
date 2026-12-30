<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Contracts\Condition;
use App\Modules\Communications\Actions\EmailTimeline;
use App\Modules\Communications\Actions\ReceiveCustomerText;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Queries\ContactReachability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer has not written back" since the rule
 * started (DES-0025). Only emails that a connected mailbox brings in count.
 */
class CustomerHasNotAnswered implements Condition
{
    public function __construct(private readonly ContactReachability $reachability) {}

    public function key(): string
    {
        return 'communications.customer_has_not_answered';
    }

    public function label(): string
    {
        return __('The customer has not written back since');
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
        $since = $context['occurred_at'] ?? null;

        return $contact === null || ! is_string($since) || ! Activity::query()
            ->where('contact_id', $contact->id)
            ->whereIn('type', [EmailTimeline::RECEIVED, ReceiveCustomerText::RECEIVED])
            ->where('occurred_at', '>=', CarbonImmutable::parse($since)->utc())
            ->exists();
    }
}
