<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Pipelines\Enums\DealStatus;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Scheduling\Models\Booking;

/**
 * The panel with a deal's booked jobs on the deal page, the latest first. It
 * shows the jobs the user can see and whether they can book another one.
 */
class BookingsOfDeal
{
    private const int LISTED = 20;

    public function __construct(private readonly BookingTimes $times) {}

    /**
     * @return array{dealId: int, bookings: list<array{id: int, time: string, technician: string, status: string}>, total: int, canCreate: bool}
     */
    public function handle(Deal $deal, User $user): array
    {
        $query = Booking::query()->visibleTo($user, Booking::VIEW_PERMISSION)->where('bookings.deal_id', $deal->id);

        return [
            'dealId' => $deal->id,
            'total' => (clone $query)->count(),
            'bookings' => array_values($query
                ->with('technician:id,name')
                ->orderByDesc('bookings.starts_at')
                ->orderByDesc('bookings.id')
                ->limit(self::LISTED)
                ->get()
                ->map(fn (Booking $booking): array => [
                    'id' => $booking->id,
                    'time' => $this->times->of($booking),
                    'technician' => $booking->technician->name,
                    'status' => $booking->status->value,
                ])
                ->all()),
            'canCreate' => $deal->status === DealStatus::Open && $user->can(Booking::CREATE_PERMISSION),
        ];
    }
}
