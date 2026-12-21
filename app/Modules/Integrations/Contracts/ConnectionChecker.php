<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;

/**
 * A provider's cheap health check (DES-0004 "Health"): a token debug or an
 * account read with the connection's credentials. Named by
 * `ProviderDefinition::$checker` and run by `Actions\CheckConnection` on the
 * `integrations` queue.
 *
 * Return a failed result rather than throwing; an exception is caught and
 * stored as a generic message, never with its own text.
 */
interface ConnectionChecker
{
    public function check(IntegrationConnection $connection): ConnectionCheckResult;
}
