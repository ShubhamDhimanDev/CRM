<?php

namespace App\Modules\Quotes\Listeners;

use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;

/**
 * Gives a deal's quotes to its new owner and team (DES-0009 "Listeners"). An
 * accepted quote stays with the owner it was accepted under. The deal's own
 * audit entry tells of the change. Runs also while Quotes is switched off, so
 * nothing is out of step later.
 */
class MoveQuotesToDealOwner
{
    public function handle(DealOwnerChanged $event): void
    {
        $deal = Deal::query()->withTrashed()->find($event->dealId, ['id', 'owner_id', 'team_id']);

        if ($deal === null) {
            return;
        }

        Quote::query()
            ->where('deal_id', $deal->id)
            ->where('status', '!=', QuoteStatus::Accepted)
            ->toBase()
            ->update(['owner_id' => $deal->owner_id, 'team_id' => $deal->team_id]);
    }
}
