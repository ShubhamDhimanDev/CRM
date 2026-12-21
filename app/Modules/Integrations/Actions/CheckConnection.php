<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs a connection's health check (DES-0004 "Health") and stores the
 * result: `active` and `last_success_at`, or `error` (`revoked` when the
 * provider refused the credentials for good), `last_error_at` and a
 * sanitised `last_error`. A change of status dispatches
 * `ConnectionStatusChanged` after commit. The times stored are when the
 * check started, so checks that overlap can be told apart.
 *
 * Only `pending`, `active` and `error` connections of a registered provider
 * with a checker are checked; anything else is returned unchanged. A result
 * is dropped when the secrets or settings were changed while the check ran
 * (the change queued its own check), or when a check that started later has
 * stored its result already. Secrets that cannot be read fail the check
 * without calling the provider.
 *
 * Secrets never leave through this path: a failure message has every
 * credential value replaced and is cut to the column width, and an
 * exception thrown by the checker is neither rethrown nor reported with its
 * text (it may echo a request or a key): the stored message is generic and
 * the log line names only the provider, the connection and the exception
 * class.
 */
class CheckConnection
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    public function handle(IntegrationConnection $connection): ConnectionStatus
    {
        $definition = $this->providers->get($connection->provider);
        $checker = $definition === null ? null : $this->providers->checkerFor($definition);

        if ($checker === null || ! $connection->status->isCheckable()) {
            return $connection->status;
        }

        $startedAt = CarbonImmutable::now()->startOfSecond();

        try {
            $result = $connection->hasUnreadableCredentials()
                ? ConnectionCheckResult::failed(IntegrationConnection::unreadableCredentialsMessage())
                : $checker->check($connection);
        } catch (Throwable $exception) {
            Log::warning('Integration connection check threw an exception.', [
                'provider' => $connection->provider,
                'connection_id' => $connection->id,
                'exception' => $exception::class,
            ]);

            $result = ConnectionCheckResult::failed(__('The check failed unexpectedly. Try again later.'));
        }

        return $this->recordConnectionResult->handle($connection, $result, $startedAt);
    }
}
