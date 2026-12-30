<?php

namespace App\Modules\Communications\Automation;

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Contracts\Condition;
use App\Modules\Communications\Actions\EmailTimeline;
use App\Modules\Communications\Actions\ReceiveCustomerText;
use App\Modules\Communications\CommunicationsModule;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Models\Chat;
use App\Modules\Communications\Models\ChatMessage;
use App\Modules\Communications\Queries\ContactReachability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the customer has not written back" since the rule
 * started (DES-0025). Emails that a connected mailbox brings in count, and
 * messages in a chat (DES-0036).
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

        if ($contact === null || ! is_string($since)) {
            return true;
        }

        $since = CarbonImmutable::parse($since)->utc();

        return ! Activity::query()
            ->where('contact_id', $contact->id)
            ->whereIn('type', [EmailTimeline::RECEIVED, ReceiveCustomerText::RECEIVED])
            ->where('occurred_at', '>=', $since)
            ->exists()
            && ! ChatMessage::query()
                ->whereIn('chat_id', Chat::query()->select('id')->where('contact_id', $contact->id))
                ->where('direction', ChatDirection::Inbound)
                ->where('kind', '!=', ChatMessageKind::Notice)
                ->where('occurred_at', '>=', $since)
                ->exists();
    }
}
