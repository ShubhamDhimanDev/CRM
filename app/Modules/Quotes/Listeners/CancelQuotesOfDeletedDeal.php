<?php

namespace App\Modules\Quotes\Listeners;

use App\Modules\Pipelines\Events\DealDeleted;
use App\Modules\Quotes\Actions\CancelQuote;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Validation\ValidationException;

/**
 * Cancels the drafts and sent quotes of a deleted deal (DES-0009
 * "Listeners"), so no customer can accept one.
 */
class CancelQuotesOfDeletedDeal
{
    public function __construct(private readonly CancelQuote $cancelQuote) {}

    public function handle(DealDeleted $event): void
    {
        $quotes = Quote::query()
            ->where('deal_id', $event->dealId)
            ->whereIn('status', [QuoteStatus::Draft, QuoteStatus::Sent])
            ->orderBy('id')
            ->get();

        foreach ($quotes as $quote) {
            try {
                $this->cancelQuote->handle(null, $quote);
            } catch (ValidationException) {
                // Accepted or cancelled meanwhile; there is nothing left to do.
            }
        }
    }
}
