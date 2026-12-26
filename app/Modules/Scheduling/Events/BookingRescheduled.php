<?php

namespace App\Modules\Scheduling\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking got another time or technician (DES-0010 "Events"), dispatched
 * after the transaction commits, with what it was before.
 */
final readonly class BookingRescheduled
{
    use Dispatchable;

    /**
     * @param  int  $move  Which move of the booking this was, from 1
     * @param  bool  $timeChanged  False when only the technician changed
     */
    public function __construct(
        public int $bookingId,
        public CarbonImmutable $oldStartsAt,
        public int $oldTechnicianId,
        public int $move,
        public bool $timeChanged,
        public ?int $actorId,
    ) {}
}
