<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A booked job was done (DES-0010 B8), dispatched after the transaction
 * commits. Billing makes the invoice on it when it is set up that way.
 */
final readonly class JobCompleted
{
    use Dispatchable;

    public function __construct(
        public int $bookingId,
        public int $dealId,
        public ?int $actorId,
    ) {}
}
