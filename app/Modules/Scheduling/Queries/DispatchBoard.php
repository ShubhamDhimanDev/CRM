<?php

namespace App\Modules\Scheduling\Queries;

use App\Models\User;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use App\Modules\Scheduling\Models\Technician;
use App\Modules\Scheduling\Models\Vehicle;
use Illuminate\Support\Collection;

/**
 * One day by technician, with vehicles and routes (DES-0022 "Dispatch"). What
 * the user sees of it is what the calendar shows them.
 */
class DispatchBoard
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CalendarRange $calendarRange,
        private readonly VehicleUse $vehicleUse,
        private readonly RouteOfDay $routeOfDay,
        private readonly BookingTimes $times,
    ) {}

    /**
     * @param  string|null  $date  `Y-m-d`; null for today
     * @return array<string, mixed>
     */
    public function handle(User $user, ?string $date): array
    {
        $calendar = $this->calendarRange->handle($user, 'day', $date, [], false);
        $windows = [];

        foreach ($calendar['bookings'] as $entry) {
            $windows[$entry['id']] = $entry['window'];
        }

        $bookings = Booking::query()
            ->whereKey(array_keys($windows))
            ->with(['deal', 'contact'])
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
        $usual = Technician::query()->whereNotNull('vehicle_id')->pluck('vehicle_id', 'user_id');
        $vehicles = Vehicle::query()->orderBy('name')->get()->keyBy('id');
        $bookable = Technician::query()->bookable()->pluck('user_id')->all();
        $origin = $this->origin();

        return [
            'date' => $calendar['date'],
            'today' => $calendar['today'],
            'previous' => $calendar['previous'],
            'next' => $calendar['next'],
            'label' => $calendar['label'],
            'technicians' => array_map(function (array $technician) use ($calendar, $bookings, $windows, $usual, $vehicles, $bookable, $origin, $user): array {
                $own = $bookings->where('technician_id', $technician['id'])->values();

                return [
                    ...$technician,
                    'canGetJobs' => in_array($technician['id'], $bookable, true),
                    'vehicle' => $this->name($vehicles, $usual->get($technician['id'])),
                    'jobs' => array_values($own->map(fn (Booking $booking): array => $this->job($booking, $user, (string) $windows[$booking->id], $usual, $vehicles))->all()),
                    'route' => $this->routeOfDay->of($own, $origin),
                    'unavailable' => [
                        ...$this->windowsOf($calendar['busy'], $technician['id'], __('Another job')),
                        ...$this->windowsOf($calendar['blocks'], $technician['id'], __('Away')),
                    ],
                ];
            }, $calendar['technicians']),
            'vehicles' => array_values($vehicles->where('is_active', true)->map(fn (Vehicle $vehicle): array => ['value' => (string) $vehicle->id, 'label' => $this->name($vehicles, $vehicle->id)])->all()),
        ];
    }

    /**
     * @param  Collection<int, int|null>  $usual  Vehicle by user
     * @param  Collection<int, Vehicle>  $vehicles
     * @return array<string, mixed>
     */
    private function job(Booking $booking, User $user, string $window, Collection $usual, Collection $vehicles): array
    {
        $isOpen = $booking->status === BookingStatus::Scheduled;
        $vehicleId = $booking->vehicle_id ?? ($isOpen ? $usual->get($booking->technician_id) : null);

        return [
            'id' => $booking->id,
            'title' => $booking->deal->title,
            'customer' => $booking->contact->display_name,
            'status' => $booking->status->value,
            'window' => $window,
            'onTheWay' => $this->times->onTheWay($booking),
            'address' => $booking->address(),
            'vehicleId' => $booking->vehicle_id,
            'vehicle' => $this->name($vehicles, $vehicleId),
            // Can happen when a usual vehicle was lent, or a job was moved.
            'vehicleAlsoWith' => $isOpen && $vehicleId !== null ? $this->vehicleUse->by($vehicleId, $booking->starts_at, $booking->ends_at, $booking->technician_id, $booking->id) : null,
            'canChange' => $isOpen && $user->can('update', $booking),
        ];
    }

    /**
     * @param  Collection<int, Vehicle>  $vehicles
     */
    private function name(Collection $vehicles, ?int $id): ?string
    {
        $vehicle = $id === null ? null : $vehicles->get($id);

        return $vehicle === null ? null : $vehicle->name.($vehicle->registration === null ? '' : " ({$vehicle->registration})");
    }

    /**
     * @param  list<array{technicianId: int, window: string|null}>  $entries
     * @return list<string>
     */
    private function windowsOf(array $entries, int $technicianId, string $what): array
    {
        $own = array_filter($entries, fn (array $entry): bool => $entry['technicianId'] === $technicianId);

        return array_values(array_map(fn (array $entry): string => $what.': '.($entry['window'] ?? __('all day')), $own));
    }

    /**
     * The address of the business, where the day starts.
     */
    private function origin(): ?string
    {
        $address = $this->settings->get(BusinessSettings::class)->address;
        $parts = array_filter([...$address['lines'], trim("{$address['locality']} {$address['region']} {$address['postcode']}")], fn (string $part): bool => $part !== '');

        return $address['lines'] === [] || $parts === [] ? null : implode(', ', $parts);
    }
}
