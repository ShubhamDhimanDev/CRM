<?php

namespace App\Modules\Quotes\Listeners;

use App\Modules\Automation\Actions\CancelScheduledActions;
use App\Modules\Pipelines\Events\DealLost;
use App\Modules\Pipelines\Events\DealWon;
use App\Modules\Quotes\Models\Quote;

/**
 * Cancels the waiting automation steps of a won or lost deal's quotes
 * (DES-0009 "Listeners"). The quotes themselves stay as they are. A deleted
 * deal needs nothing here: `CancelQuotesOfDeletedDeal` cancels its quotes,
 * and that ends their steps.
 */
class StopFollowUpsOfClosedDeal
{
    public function __construct(private readonly CancelScheduledActions $cancelScheduledActions) {}

    public function handle(DealWon|DealLost $event): void
    {
        foreach (Quote::query()->where('deal_id', $event->dealId)->orderBy('id')->get() as $quote) {
            $this->cancelScheduledActions->handle($quote);
        }
    }
}
