<?php

namespace App\Modules\Pipelines\Listeners;

use App\Modules\Activities\Events\ActivityLogged;
use App\Modules\Pipelines\Events\DealFirstContacted;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;

/**
 * Keeps a deal's first-response and last-activity times (DES-0007 "First
 * response"). `first_contacted_at` is set once, by one conditional update,
 * so two entries at the same moment cannot both claim it; deleting the call
 * later leaves it. `last_activity_at` follows the newest entry on the
 * deal's timeline. Neither touches `updated_at` or the audit log.
 */
class UpdateDealContactTimes
{
    public function handle(ActivityLogged $event): void
    {
        if ($event->contextType !== Deal::ALIAS || $event->contextId === null) {
            return;
        }

        $occurredAt = CarbonImmutable::parse($event->occurredAt);

        if ($event->countsAsContact) {
            $claimed = Deal::query()->whereKey($event->contextId)->whereNull('first_contacted_at')
                ->toBase()->update(['first_contacted_at' => $occurredAt]);

            if ($claimed === 1) {
                DealFirstContacted::dispatch($event->contextId);
            }
        }

        Deal::query()->whereKey($event->contextId)
            ->where(fn ($query) => $query->whereNull('last_activity_at')->orWhere('last_activity_at', '<', $occurredAt))
            ->toBase()->update(['last_activity_at' => $occurredAt]);
    }
}
