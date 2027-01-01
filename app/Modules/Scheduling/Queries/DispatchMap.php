<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Scheduling\Actions\LocateAddresses;
use App\Modules\Scheduling\Contracts\MapProvider;
use App\Modules\Scheduling\Data\MapPlace;

/**
 * Where the jobs of a dispatch board and the business are (DES-0041).
 *
 * @phpstan-type Place array{latitude: float, longitude: float, isExact: bool}
 */
class DispatchMap
{
    public function __construct(
        private readonly Settings $settings,
        private readonly DispatchBoard $board,
        private readonly LocateAddresses $locateAddresses,
    ) {}

    /**
     * @param  array<string, mixed>  $board  Of `DispatchBoard`: only what the user may see is looked up
     * @return array{date: string, places: list<array{jobId: int, place: Place|null}>, business: Place|null, pending: int, failed: bool}
     */
    public function handle(MapProvider $provider, array $board): array
    {
        /** @var array{date: string, technicians: list<array{jobs: list<array{id: int, address: string|null}>}>} $board */
        $addresses = [];

        foreach ($board['technicians'] as $technician) {
            foreach ($technician['jobs'] as $job) {
                if ($job['address'] !== null) {
                    $addresses[$job['id']] = $job['address'];
                }
            }
        }

        $business = $this->board->origin();
        $found = $this->locateAddresses->handle(
            $provider,
            array_values(array_unique([...($business === null ? [] : [$business]), ...array_values($addresses)])),
            $this->settings->get(BusinessSettings::class)->address['country'],
        );
        $places = [];

        foreach ($addresses as $jobId => $address) {
            if (array_key_exists($address, $found['places'])) {
                $places[] = ['jobId' => $jobId, 'place' => $this->place($found['places'][$address])];
            }
        }

        return [
            'date' => $board['date'],
            'places' => $places,
            'business' => $business === null ? null : $this->place($found['places'][$business] ?? null),
            'pending' => $found['pending'],
            'failed' => $found['failed'],
        ];
    }

    /**
     * @return Place|null
     */
    private function place(?MapPlace $place): ?array
    {
        return $place === null ? null : ['latitude' => $place->latitude, 'longitude' => $place->longitude, 'isExact' => $place->isExact];
    }
}
