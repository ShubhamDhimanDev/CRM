<?php

namespace App\Modules\Quotes\Automation;

use App\Modules\Automation\Contracts\Condition;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\QuotesModule;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule condition "the quote still waits for an answer" (DES-0008
 * "Conditions"): sent, and not accepted, replaced or cancelled. An expired
 * quote counts too, because a call can still win the customer.
 */
class QuoteIsOpen implements Condition
{
    public function key(): string
    {
        return 'quotes.quote_is_open';
    }

    public function label(): string
    {
        return __('The quote still waits for an answer');
    }

    public function module(): string
    {
        return QuotesModule::key();
    }

    public function paramRules(): array
    {
        return [];
    }

    public function passes(Model $subject, array $params, array $context): bool
    {
        return $subject instanceof Quote && $subject->status === QuoteStatus::Sent;
    }
}
