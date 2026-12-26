<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A job was booked (DES-0010 "Events"), dispatched after the transaction
 * commits.
 */
final readonly class BookingCreated
{
    use Dispatchable;

    public function __construct(
        public int $bookingId,
        public ?int $actorId,
    ) {}
}
