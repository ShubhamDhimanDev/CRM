<?php

namespace App\Modules\Scheduling\Data;

use Carbon\CarbonImmutable;

/**
 * One window of the daily grid (DES-0010 B2): its local day and start and end
 * time, and the same as UTC instants.
 */
final readonly class BookingWindow
{
    /**
     * @param  string  $date  `Y-m-d`
     * @param  string  $start  `H:i`, which names the window on its day
     * @param  string  $end  `H:i`
     */
    public function __construct(
        public string $date,
        public string $start,
        public string $end,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    public function overlaps(CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return $start->lessThan($this->endsAt) && $end->greaterThan($this->startsAt);
    }
}
