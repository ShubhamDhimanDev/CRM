<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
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
    public function __construct(private readonly ProviderRegistry $providers) {}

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

        return $this->store($connection, $result, $startedAt);
    }

    private function store(IntegrationConnection $checked, ConnectionCheckResult $result, CarbonImmutable $startedAt): ConnectionStatus
    {
        return DB::transaction(function () use ($checked, $result, $startedAt): ConnectionStatus {
            $connection = IntegrationConnection::query()->lockForUpdate()->findOrFail($checked->id);

            if (! $connection->status->isCheckable()
                || $connection->getRawOriginal('credentials') !== $checked->getRawOriginal('credentials')
                || ! $connection->hasSettings($checked->settings ?? [])
                || $connection->lastCheckedAt()?->greaterThan($startedAt)) {
                return $connection->status;
            }

            $from = $connection->status;

            if ($result->successful) {
                $connection->forceFill([
                    'status' => ConnectionStatus::Active,
                    'last_success_at' => $startedAt,
                    'last_error' => null,
                ]);
            } else {
                $connection->forceFill([
                    'status' => $result->revoked ? ConnectionStatus::Revoked : ConnectionStatus::Error,
                    'last_error_at' => $startedAt,
                    'last_error' => $this->sanitise($connection, $result->message),
                ]);
            }

            $connection->save();

            if ($connection->status !== $from) {
                DB::afterCommit(fn () => ConnectionStatusChanged::dispatch($connection->id, $connection->provider, $from, $connection->status));
            }

            return $connection->status;
        });
    }

    /**
     * The message with every credential value of the connection redacted,
     * cut to the width of `last_error`.
     */
    private function sanitise(IntegrationConnection $connection, ?string $message): string
    {
        $message = trim((string) $message) === '' ? __('The check failed.') : (string) $message;

        return Str::limit($connection->secrets()->redact($message), IntegrationConnection::MAX_ERROR_LENGTH - 3);
    }
}
