<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booking was cancelled (DES-0010 "Events"), dispatched after the
 * transaction commits. Without an actor when its deal was lost or deleted.
 */
final readonly class BookingCancelled
{
    use Dispatchable;

    public function __construct(
        public int $bookingId,
        public ?int $actorId,
    ) {}
}
