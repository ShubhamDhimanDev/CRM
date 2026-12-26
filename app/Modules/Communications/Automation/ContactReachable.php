<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Communications\Queries\MessageChannels;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer can be reached". False for a record
 * without a contact.
 */
class ContactReachable implements Condition
{
    public function __construct(
        private readonly ContactReachability $reachability,
        private readonly MessageChannels $channels,
    ) {}

    public function key(): string
    {
        return 'communications.contact_reachable';
    }

    public function label(): string
    {
        return $this->channels->has(ChannelType::Sms)
            ? __('The customer has an email address or phone number')
            : __('The customer has an email address');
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
        return $this->reachability->isReachableThrough($subject);
    }
}
