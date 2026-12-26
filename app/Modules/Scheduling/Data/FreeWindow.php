<?php

namespace App\Modules\Scheduling\Data;

/**
 * A window in which a technician can still take a job (`Queries\FreeWindows`).
 */
final readonly class FreeWindow
{
    /**
     * @param  int  $technicianId  The user's id
     * @param  int  $remaining  How many more jobs fit
     */
    public function __construct(
        public BookingWindow $window,
        public int $technicianId,
        public int $remaining,
    ) {}
}
