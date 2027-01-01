<?php

namespace App\Modules\Integrations\Adapters\GoogleMaps;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Google's Geocoding API, version 3: it answers HTTP 200 with a `status` of
 * its own, also when it refuses the key. The address is in the query, which
 * is never logged.
 */
class GoogleGeocoding
{
    public const string FOUND = 'OK';

    public const string NOTHING_FOUND = 'ZERO_RESULTS';

    public const string UNREADABLE = 'INVALID_REQUEST';

    public const string REFUSED = 'REQUEST_DENIED';

    private const string BASE_URL = 'https://maps.googleapis.com';

    public function __construct(private readonly CallProvider $callProvider) {}

    /**
     * @return array{status: string, result: array<mixed>} The best match, empty when there is none
     *
     * @throws IntegrationRequestFailed
     */
    public function find(IntegrationConnection $connection, string $address, ?string $country): array
    {
        $response = $this->callProvider->handle($connection, self::BASE_URL, fn (PendingRequest $http): Response => $http->get('maps/api/geocode/json', array_filter([
            'address' => $address,
            'region' => self::region($country),
            'key' => $connection->secrets()->get('server_key'),
        ], fn (?string $value): bool => $value !== null)), userIsWaiting: true);

        $status = $response->json('status');
        $result = $response->json('results.0');

        return ['status' => is_string($status) ? $status : '', 'result' => is_array($result) ? $result : []];
    }

    /**
     * Why there is no position, for administrators.
     */
    public static function problem(string $status): string
    {
        return match ($status) {
            self::REFUSED => __('Google did not accept the key for the server. Check that it allows the Geocoding API and the IP address of your server.'),
            'OVER_DAILY_LIMIT' => __('Google needs a billing account, or a limit you set is reached.'),
            'OVER_QUERY_LIMIT' => __('The limit of requests to Google is reached.'),
            default => __('Google Maps gave no clear answer.'),
        };
    }

    /**
     * Google wants the ending of websites, which only differs for the
     * United Kingdom.
     */
    private static function region(?string $country): ?string
    {
        return $country === null ? null : ($country === 'GB' ? 'uk' : strtolower($country));
    }
}
