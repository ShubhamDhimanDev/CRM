<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Scheduling\Contracts\MapProvider;
use App\Modules\Scheduling\Contracts\MapUnavailable;
use App\Modules\Scheduling\Data\MapPlace;
use App\Modules\Scheduling\Models\AddressLocation;
use Carbon\CarbonImmutable;

/**
 * Finds addresses on the map (DES-0041). Somebody waits for the answer, so
 * only a few unknown addresses are looked up at a time; the page asks again
 * while some are left.
 */
class LocateAddresses
{
    public const int LOOKUPS_MAX = 10;

    /**
     * @param  list<string>  $addresses
     * @param  string|null  $country  Where to look first, two capital letters
     * @return array{places: array<string, MapPlace|null>, pending: int, failed: bool} Places by address, null for one the service does not know; `pending` addresses are not looked up yet
     */
    public function handle(MapProvider $provider, array $addresses, ?string $country): array
    {
        $hashes = [];

        foreach ($addresses as $address) {
            $hashes[$address] = AddressLocation::hashOf($address, $country);
        }

        $known = AddressLocation::usable()->whereIn('address_hash', array_unique(array_values($hashes)))->get()->keyBy('address_hash');
        $places = [];
        $pending = [];
        $lookups = 0;
        $failed = false;

        foreach ($hashes as $address => $hash) {
            if (! $known->has($hash) && ! $failed && $lookups < self::LOOKUPS_MAX) {
                $lookups++;

                try {
                    $known->put($hash, $this->store($hash, $provider->locate($address, $country)));
                } catch (MapUnavailable) {
                    $failed = true;
                }
            }

            $location = $known->get($hash);

            if ($location === null) {
                $pending[$hash] = true;
            } else {
                $places[$address] = $location->place();
            }
        }

        return ['places' => $places, 'pending' => count($pending), 'failed' => $failed];
    }

    private function store(string $hash, ?MapPlace $place): AddressLocation
    {
        // Two people may open the map of a day at the same time.
        AddressLocation::query()->upsert([[
            'address_hash' => $hash,
            'latitude' => $place?->latitude,
            'longitude' => $place?->longitude,
            'is_exact' => $place !== null && $place->isExact,
            'located_at' => CarbonImmutable::now(),
        ]], ['address_hash']);

        return AddressLocation::query()->where('address_hash', $hash)->sole();
    }
}
