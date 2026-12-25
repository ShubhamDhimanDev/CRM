<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Events\QuoteCancelled;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a draft or a sent quote (DES-0009 T6: quotes are never deleted).
 * The customer's link stops working. `QuoteCancelled` is dispatched after
 * commit. The caller authorises `update` on the quote.
 */
class CancelQuote
{
    public function __construct(
        private readonly RevokePublicLinks $revokePublicLinks,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly QuoteTimeline $timeline,
    ) {}

    /**
     * @throws ValidationException keyed `quote`
     */
    public function handle(?User $actor, Quote $quote): Quote
    {
        return DB::transaction(function () use ($actor, $quote): Quote {
            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);

            if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
                throw ValidationException::withMessages(['quote' => __('Only a draft or a sent quote can be cancelled.')]);
            }

            $quote->fill(['status' => QuoteStatus::Cancelled, 'cancelled_at' => now()])->save();
            $this->revokePublicLinks->handle($quote);
            $this->cancelScheduledActions->handle($quote);
            $this->timeline->cancelled($quote, $actor);

            DB::afterCommit(fn () => QuoteCancelled::dispatch($quote->id, $actor?->id));

            return $quote;
        });
    }
}
