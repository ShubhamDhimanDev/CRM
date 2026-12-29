<?php

namespace App\Modules\Scheduling\Actions;

use App\Models\User;
use App\Modules\Scheduling\Events\TechnicianOnTheWay;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Queries\JobSheet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marks that the technician left for a booked job, from its day on
 * (DES-0029). `TechnicianOnTheWay` is dispatched after commit; the rule on it
 * emails the customer. A second call changes nothing, so a double tap sends
 * one email. The caller authorises `complete` on the booking.
 */
class LeaveForJob
{
    public const int MINUTES_MIN = 5;

    public const int MINUTES_MAX = 240;

    private const int ROUNDED_TO_SECONDS = 300;

    public function __construct(
        private readonly JobSheet $jobSheet,
        private readonly BookingTimeline $timeline,
    ) {}

    /**
     * @param  int|null  $minutes  How long the way takes; null when the customer is told no time
     *
     * @throws ValidationException keyed `booking`
     */
    public function handle(?User $actor, Booking $booking, ?int $minutes): Booking
    {
        return DB::transaction(function () use ($actor, $booking, $minutes): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->assertScheduled();

            if ($booking->on_the_way_at !== null) {
                return $booking;
            }

            if (! $this->jobSheet->hasBegun($booking)) {
                throw ValidationException::withMessages(['booking' => __('You can set off for a job from its day on.')]);
            }

            $booking->fill([
                'on_the_way_at' => now(),
                'arrives_at' => $minutes === null ? null : $this->arrival($minutes),
            ])->save();

            $this->timeline->onTheWay($booking, $actor);
            DB::afterCommit(fn () => TechnicianOnTheWay::dispatch($booking->id, $actor?->id));

            return $booking;
        }, attempts: 3);
    }

    /**
     * Rounded up to five minutes: nobody knows it to the minute.
     */
    private function arrival(int $minutes): CarbonImmutable
    {
        $seconds = CarbonImmutable::now('UTC')->addMinutes($minutes)->getTimestamp();

        return CarbonImmutable::createFromTimestamp((int) ceil($seconds / self::ROUNDED_TO_SECONDS) * self::ROUNDED_TO_SECONDS, 'UTC');
    }
}
