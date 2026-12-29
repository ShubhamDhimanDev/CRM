<?php

namespace App\Modules\Scheduling\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The technician left for a booked job (DES-0029), dispatched after the
 * transaction commits.
 */
final readonly class TechnicianOnTheWay
{
    use Dispatchable;

    public function __construct(
        public int $bookingId,
        public ?int $actorId,
    ) {}
}
