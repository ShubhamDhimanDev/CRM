<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Data\ServicedVehicle;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which services have a job booked already (DES-0028), so the customer is not
 * reminded of them. When a job does not say what it is for, it counts for
 * everything of that contact.
 */
class BookedServices
{
    public function __construct(private readonly VehiclesOfDeal $vehicles) {}

    /**
     * @param  Collection<int, ServiceReminder>  $reminders
     * @return array<int, Booking> The next job, by the id of the reminder
     */
    public function handle(Collection $reminders): array
    {
        $assetIds = $reminders->pluck('company_asset_id')->filter()->unique()->values()->all();

        $bookings = $reminders->isEmpty() ? collect() : Booking::query()
            ->with(['deal.assets', 'deal.customFieldValues', 'deal.customFieldMultiValues'])
            ->where('status', BookingStatus::Scheduled)
            // A job of today may not have been marked done yet.
            ->where('ends_at', '>', now()->subDay())
            ->where(fn (Builder $query): Builder => $query
                ->whereIn('contact_id', $reminders->pluck('contact_id')->unique()->values()->all())
                ->when($assetIds !== [], fn (Builder $query): Builder => $query
                    ->orWhereIn('deal_id', DB::table('deal_assets')->whereIn('company_asset_id', $assetIds)->select('deal_id'))))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        $booked = [];

        foreach ($bookings as $booking) {
            $vehicles = $this->vehicles->handle($booking->deal);

            foreach ($reminders as $reminder) {
                if (! isset($booked[$reminder->id]) && array_any($vehicles, fn (ServicedVehicle $vehicle): bool => $vehicle->isUnknown()
                    ? $booking->contact_id === $reminder->contact_id
                    : $vehicle->isOf($reminder) && ($vehicle->asset !== null || $booking->contact_id === $reminder->contact_id))) {
                    $booked[$reminder->id] = $booking;
                }
            }
        }

        return $booked;
    }
}
