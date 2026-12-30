<?php

namespace App\Modules\Integrations\Adapters\Xero;

use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Whether Xero still lets the CRM into the organisation (DES-0004 "Health").
 * It also keeps the sign-in alive, which ends after 60 days without use.
 */
class XeroConnectionChecker implements ConnectionChecker
{
    public function __construct(private readonly XeroApi $xero) {}

    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        try {
            $this->xero->call($connection, fn (PendingRequest $http): Response => $http->get('api.xro/2.0/Organisation'));

            return ConnectionCheckResult::passed();
        } catch (IntegrationRequestFailed $exception) {
            // Out of calls for today, but the sign-in works.
            return $exception->status === 429
                ? ConnectionCheckResult::passed()
                : ConnectionCheckResult::failed($exception->getMessage(), revoked: $exception->errorCode === XeroApi::INVALID_GRANT);
        }
    }
}
