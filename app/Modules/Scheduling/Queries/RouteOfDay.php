<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;

/**
 * The jobs of a technician on one day as a route in Google Maps (DES-0022
 * "Dispatch"). A link with the addresses needs no key and no account.
 */
class RouteOfDay
{
    /**
     * Google takes nine stops on the way and a destination.
     */
    private const int STOPS_MAX = 10;

    private const int LENGTH_MAX = 2048;

    /**
     * @param  iterable<Booking>  $bookings  Of one technician and day, in order; those done or cancelled are left out
     * @param  string|null  $origin  Where the route starts; null for where the reader is
     * @return array{url: string, stops: int, leftOut: int}|null Null without any address
     */
    public function of(iterable $bookings, ?string $origin = null): ?array
    {
        $addresses = [];
        $leftOut = 0;

        foreach ($bookings as $booking) {
            if ($booking->status !== BookingStatus::Scheduled) {
                continue;
            }

            $address = $booking->address();

            if ($address === null) {
                $leftOut++;
            } elseif (end($addresses) !== $address) {
                $addresses[] = $address;
            }
        }

        $leftOut += max(0, count($addresses) - self::STOPS_MAX);
        $addresses = array_slice($addresses, 0, self::STOPS_MAX);

        while (count($addresses) > 1 && strlen($this->url($addresses, $origin)) > self::LENGTH_MAX) {
            array_pop($addresses);
            $leftOut++;
        }

        return $addresses === [] ? null : ['url' => $this->url($addresses, $origin), 'stops' => count($addresses), 'leftOut' => $leftOut];
    }

    /**
     * @param  non-empty-list<string>  $addresses
     */
    private function url(array $addresses, ?string $origin): string
    {
        $destination = array_pop($addresses);

        return 'https://www.google.com/maps/dir/?'.http_build_query(array_filter([
            'api' => '1',
            'origin' => $origin,
            'destination' => $destination,
            // An address with the sign between two stops would be read as two.
            'waypoints' => implode('|', array_map(fn (string $address): string => str_replace('|', ' ', $address), $addresses)),
            'travelmode' => 'driving',
        ], fn (?string $value): bool => $value !== null && $value !== ''), encoding_type: PHP_QUERY_RFC3986);
    }
}
