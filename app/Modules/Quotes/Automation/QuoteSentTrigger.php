<?php

namespace App\Modules\Quotes\Automation;

use App\Modules\Automation\Contracts\Trigger;
use App\Modules\Quotes\Events\QuoteSent;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\QuotesModule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The rule trigger "a quote was sent" (DES-0008 "Triggers"); its subject is
 * the quote.
 */
class QuoteSentTrigger implements Trigger
{
    public function key(): string
    {
        return 'quotes.quote_sent';
    }

    public function label(): string
    {
        return __('A quote is sent');
    }

    public function module(): string
    {
        return QuotesModule::key();
    }

    public function event(): string
    {
        return QuoteSent::class;
    }

    public function subject(object $event): ?Model
    {
        return $event instanceof QuoteSent ? Quote::query()->find($event->quoteId) : null;
    }

    public function anchors(): array
    {
        return [];
    }

    public function anchorLabel(string $anchor): string
    {
        return $anchor;
    }

    public function anchorTime(Model $subject, string $anchor): ?CarbonImmutable
    {
        return null;
    }
}
