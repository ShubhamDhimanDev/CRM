<?php

namespace App\Modules\Scheduling\Data;

/**
 * What somebody wants to book: a technician and one or more windows in a row
 * on one day.
 */
final readonly class BookingSlot
{
    /**
     * @param  int  $technicianId  The user's id
     * @param  string  $date  `Y-m-d`, in the install timezone
     * @param  string  $firstWindow  `H:i`, the start of the first window
     * @param  int  $windows  How many windows
     */
    public function __construct(
        public int $technicianId,
        public string $date,
        public string $firstWindow,
        public int $windows = 1,
    ) {}
}
