<?php

namespace App\Modules\Quotes\Actions;

use App\Models\User;
use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Platform\Actions\RevokePublicLinks;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Events\QuoteSuperseded;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Puts a quote out of force because another one took its place (DES-0009 T7):
 * the customer can no longer open or accept it. `QuoteSuperseded` follows
 * after commit. Called by the Actions of Quotes, inside their transaction.
 */
class SupersedeQuote
{
    public function __construct(
        private readonly RevokePublicLinks $revokePublicLinks,
        private readonly CancelScheduledActions $cancelScheduledActions,
        private readonly QuoteTimeline $timeline,
    ) {}

    /**
     * @param  int  $quoteId  Left alone unless it is a draft or sent
     */
    public function handle(int $quoteId, Quote $replacement, ?User $actor): void
    {
        $quote = Quote::query()->lockForUpdate()->findOrFail($quoteId);

        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent], true)) {
            return;
        }

        $quote->fill(['status' => QuoteStatus::Superseded, 'superseded_at' => now()])->save();
        $this->revokePublicLinks->handle($quote);
        $this->cancelScheduledActions->handle($quote);
        $this->timeline->superseded($quote, $replacement, $actor);

        DB::afterCommit(fn () => QuoteSuperseded::dispatch($quote->id, $replacement->id, $actor?->id));
    }
}
