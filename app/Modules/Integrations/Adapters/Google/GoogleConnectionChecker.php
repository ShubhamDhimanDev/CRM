<?php

namespace App\Modules\Integrations\Adapters\Google;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Whether Google still accepts the sign-in of a mailbox (DES-0004 "Health").
 */
class GoogleConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly GoogleApi $google) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        try {
            $this->google->gmail($connection, fn (PendingRequest $http): Response => $http->get('gmail/v1/users/me/profile'));

            return ConnectionCheckResult::passed();
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed($exception->getMessage(), revoked: $exception->errorCode === GoogleApi::INVALID_GRANT);
        }
    }
}
