<?php

namespace App\Modules\Integrations\Adapters\GoogleMaps;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * Whether Google accepts the key for the server (DES-0004 "Health"). The key
 * for the website only works in a browser: the map says when it is refused.
 */
class GoogleMapsConnectionChecker implements ConnectionChecker
{
    /**
     * Google's own office, so no address of a customer is sent.
     */
    private const string ADDRESS = '1600 Amphitheatre Parkway, Mountain View, CA';

    public function __construct(private readonly GoogleGeocoding $geocoding) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        if ($connection->setting('browser_key') === $connection->secrets()->get('server_key')) {
            return ConnectionCheckResult::failed(__('Use two different keys: the one for the website is public.'));
        }

        try {
            $status = $this->geocoding->find($connection, self::ADDRESS, null)['status'];
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed($exception->getMessage());
        }

        return in_array($status, [GoogleGeocoding::FOUND, GoogleGeocoding::NOTHING_FOUND], true)
            ? ConnectionCheckResult::passed()
            : ConnectionCheckResult::failed(GoogleGeocoding::problem($status));
    }
}
