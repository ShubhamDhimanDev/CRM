<?php

namespace App\Modules\Scheduling\Listeners;

use App\Modules\Pipelines\Events\DealOwnerChanged;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;

/**
 * Gives the jobs still to be done for a deal to its new owner and team
 * (DES-0010 "Events and listeners"). The deal's own audit entry tells of the
 * change. Runs also while Scheduling is switched off, so nothing is out of
 * step later.
 */
class MoveBookingsToDealOwner
{
    public function handle(DealOwnerChanged $event): void
    {
        $deal = Deal::query()->withTrashed()->find($event->dealId, ['id', 'owner_id', 'team_id']);

        if ($deal === null) {
            return;
        }

        Booking::query()
            ->where('deal_id', $deal->id)
            ->where('status', BookingStatus::Scheduled)
            ->toBase()
            ->update(['owner_id' => $deal->owner_id, 'team_id' => $deal->team_id]);
    }
}
