<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Activities\Actions\RecordTimelineEntry;
use App\Modules\Activities\Data\TimelineEntry;
use App\Modules\Activities\Models\Activity;
use App\Modules\Quotes\Models\Quote;

/**
 * The entries Quotes writes on the timeline of the deal (DES-0009
 * "Timeline"). Call them inside the transaction that makes the change.
 */
class QuoteTimeline
{
    public const string SENT = 'quotes.sent';

    public const string ACCEPTED = 'quotes.accepted';

    public const string SUPERSEDED = 'quotes.superseded';

    public const string CANCELLED = 'quotes.cancelled';

    public function __construct(private readonly RecordTimelineEntry $recordTimelineEntry) {}

    public function sent(Quote $quote, ?User $actor): Activity
    {
        return $this->record($quote, self::SENT, __('Quote :number sent', ['number' => $quote->number]), $actor);
    }

    public function accepted(Quote $quote): Activity
    {
        return $this->record($quote, self::ACCEPTED, __('Quote :number accepted online by :name', ['number' => $quote->number, 'name' => (string) $quote->accepted_name]), null);
    }

    public function superseded(Quote $quote, Quote $replacement, ?User $actor): Activity
    {
        return $this->record($quote, self::SUPERSEDED, __('Quote :number replaced by :replacement', ['number' => $quote->number, 'replacement' => $replacement->number]), $actor);
    }

    public function cancelled(Quote $quote, ?User $actor): Activity
    {
        return $this->record($quote, self::CANCELLED, __('Quote :number cancelled', ['number' => $quote->number]), $actor);
    }

    private function record(Quote $quote, string $type, string $summary, ?User $actor): Activity
    {
        return $this->recordTimelineEntry->handle(new TimelineEntry(
            type: $type,
            subject: $quote,
            summary: $summary,
            context: $quote->deal,
            contactId: $quote->contact_id,
            actor: $actor,
            properties: ['quote_id' => $quote->id, 'number' => $quote->number, 'total' => $quote->total->storageValue()],
        ));
    }
}
