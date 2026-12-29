<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Data\Settings\FollowUpSettings;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Queries\ContactReachability;
use App\Modules\Platform\Contracts\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "a review can be asked for" (DES-0025, #57): the address
 * of the review page is set, and this customer was not asked lately.
 */
class ReviewCanBeAsked implements Condition
{
    /**
     * The template every module asks for a review with.
     */
    public const string TEMPLATE = 'review_request';

    public function __construct(
        private readonly Settings $settings,
        private readonly ContactReachability $reachability,
    ) {}

    public function key(): string
    {
        return 'communications.review_can_be_asked';
    }

    public function label(): string
    {
        return __('The review link is set and the customer was not asked lately');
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
        $settings = $this->settings->get(FollowUpSettings::class);
        $contact = $this->reachability->contactOf($subject);

        return $settings->review_url !== null && $contact !== null && ! CustomerMessage::query()
            ->where('contact_id', $contact->id)
            ->where('template_key', self::TEMPLATE)
            ->whereIn('status', [MessageStatus::Queued, MessageStatus::Sent])
            ->where('created_at', '>', now()->subDays($settings->review_interval_days))
            ->exists();
    }
}
