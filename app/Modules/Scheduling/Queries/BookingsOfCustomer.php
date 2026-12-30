<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Platform\Data\CursorPage;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use Illuminate\Database\Eloquent\Builder;

/**
 * The jobs a customer sees in the portal (DES-0031), with what the emails
 * about a job tell them. Name every key here, so that nothing internal slips
 * in: no title of the deal, no notes, no full name of the technician.
 *
 * @phpstan-type CustomerBookingRow array{id: int, day: string, window: string, address: string|null, technician: string, onTheWay: array{since: string, arrival: string|null}|null, status: string}
 */
class BookingsOfCustomer
{
    private const int PER_PAGE = 20;

    private const int UPCOMING_MAX = 10;

    public function __construct(private readonly BookingTimes $times) {}

    /**
     * Booked and not over yet, the next one first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return list<CustomerBookingRow>
     */
    public function upcoming(array $contactIds): array
    {
        $bookings = $this->ofContacts($contactIds)
            ->where('status', BookingStatus::Scheduled)
            ->where('ends_at', '>=', now())
            ->orderBy('starts_at')->orderBy('id')->limit(self::UPCOMING_MAX)->get();

        return array_values($bookings->map(fn (Booking $booking): array => $this->row($booking))->all());
    }

    /**
     * All of them, the latest day first.
     *
     * @param  non-empty-list<int>  $contactIds
     * @return array{data: list<CustomerBookingRow>, prev_page_url: string|null, next_page_url: string|null}
     */
    public function page(array $contactIds): array
    {
        $bookings = $this->ofContacts($contactIds)->orderByDesc('starts_at')->orderByDesc('id')->cursorPaginate(self::PER_PAGE);

        return CursorPage::of($bookings, fn (Booking $booking): array => $this->row($booking));
    }

    /**
     * @param  non-empty-list<int>  $contactIds
     * @return Builder<Booking>
     */
    private function ofContacts(array $contactIds): Builder
    {
        return Booking::query()->with('technician')->whereIn('contact_id', $contactIds);
    }

    /**
     * @return CustomerBookingRow
     */
    private function row(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'day' => $this->times->day($booking->local_date),
            'window' => $this->times->window($booking->starts_at, $booking->ends_at),
            'address' => $booking->address(),
            'technician' => explode(' ', trim($booking->technician->name))[0],
            'onTheWay' => $this->times->onTheWay($booking),
            'status' => $booking->status->value,
        ];
    }
}
