<?php

namespace App\Modules\Integrations\Adapters\GoogleMaps;

use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Scheduling\Contracts\MapProvider;
use App\Modules\Scheduling\Contracts\MapUnavailable;
use App\Modules\Scheduling\Data\MapPlace;
use App\Modules\Scheduling\Data\MapSetup;
use Carbon\CarbonImmutable;

/**
 * The map of the dispatch board (#59, DES-0041), with the client's own Google
 * Cloud project. Two keys: Google restricts one either to a website or to a
 * server, and the one of the website is public.
 */
class GoogleMaps implements MapProvider
{
    public const string KEY = 'google_maps';

    public const string LABEL = 'Google Maps';

    /**
     * What Google's guide asks for, with scripts only from its map servers.
     */
    private const array PAGE_SOURCES = [
        'script-src' => ['https://maps.googleapis.com', 'https://maps.gstatic.com', "'unsafe-eval'", 'blob:'],
        'connect-src' => ["'self'", 'https://*.googleapis.com', 'https://*.google.com', 'https://*.gstatic.com', 'data:', 'blob:'],
        'style-src' => ['https://fonts.googleapis.com'],
        'font-src' => ['https://fonts.gstatic.com'],
        'frame-src' => ["'self'", 'https://*.google.com'],
        'worker-src' => ["'self'", 'blob:'],
    ];

    /**
     * How sure Google is of a position that is the building itself.
     */
    private const array EXACT = ['ROOFTOP', 'RANGE_INTERPOLATED'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly GoogleGeocoding $geocoding,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    /**
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('browser_key', 'Key for the website', help: 'Restricted to the address of this CRM and to the Maps JavaScript API. Everybody who opens the map can read it.'),
            new ProviderField('map_id', 'Map ID', help: 'In the Google Maps Platform under Map management. Google needs it to draw the jobs.'),
            new ProviderField('server_key', 'Key for the server', secret: true, help: 'A second key, restricted to the IP address of your server and to the Geocoding API. It finds the addresses.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open console.cloud.google.com, create a project and add a billing account. Google charges above a free number of maps and addresses a month: look up the prices there, and set a budget alert and daily quotas.',
            'Under APIs & Services, switch on the Maps JavaScript API and the Geocoding API.',
            'Create a key for the website. Restrict it to websites with the address of this CRM, such as https://crm.example.com/*, and to the Maps JavaScript API.',
            'Create a second key for the server. Restrict it to the IP address of your server and to the Geocoding API.',
            'In the Google Maps Platform under Map management, create a map ID for JavaScript.',
            'Fill in the fields below and connect. The map is then on the Dispatch page.',
        ];
    }

    public function isAvailable(): bool
    {
        return $this->setup() !== null;
    }

    public function setup(): ?MapSetup
    {
        $connection = $this->connections->for(self::KEY);
        $browserKey = (string) $connection?->setting('browser_key');
        $mapId = (string) $connection?->setting('map_id');

        return $browserKey === '' || $mapId === '' ? null : new MapSetup($browserKey, $mapId, self::PAGE_SOURCES);
    }

    public function locate(string $address, ?string $country): ?MapPlace
    {
        $connection = $this->connections->for(self::KEY) ?? throw new MapUnavailable(__('No map service is connected.'));
        $startedAt = CarbonImmutable::now()->startOfSecond();

        try {
            $answer = $this->geocoding->find($connection, $address, $country);
        } catch (IntegrationRequestFailed $exception) {
            throw new MapUnavailable($exception->getMessage());
        }

        // An address Google cannot read stays unreadable.
        if (in_array($answer['status'], [GoogleGeocoding::NOTHING_FOUND, GoogleGeocoding::UNREADABLE], true)) {
            return null;
        }

        if ($answer['status'] === GoogleGeocoding::REFUSED) {
            $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed(GoogleGeocoding::problem($answer['status'])), $startedAt);
        }

        $latitude = $answer['result']['geometry']['location']['lat'] ?? null;
        $longitude = $answer['result']['geometry']['location']['lng'] ?? null;

        if ($answer['status'] !== GoogleGeocoding::FOUND || ! is_numeric($latitude) || ! is_numeric($longitude)) {
            throw new MapUnavailable(GoogleGeocoding::problem($answer['status']));
        }

        return new MapPlace(
            (float) $latitude,
            (float) $longitude,
            isExact: ($answer['result']['partial_match'] ?? false) !== true && in_array($answer['result']['geometry']['location_type'] ?? null, self::EXACT, true),
        );
    }
}
