<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores how a check of a connection, or a call made with it, ended
 * (DES-0004 "Health"), and dispatches `ConnectionStatusChanged` after commit
 * when the status changed.
 *
 * Dropped when the connection is revoked or disconnected, when its secrets or
 * settings were changed since `$checked` was read, or when something that
 * started later has stored its result already. The message has every
 * credential value replaced and is cut to the column width.
 *
 * A provider without a health checker keeps its status on a failure: nothing
 * would ever set it back.
 */
class RecordConnectionResult
{
    public function __construct(private readonly ProviderRegistry $providers) {}

    /**
     * @param  IntegrationConnection  $checked  The connection as it was when the check or call started
     */
    public function handle(IntegrationConnection $checked, ConnectionCheckResult $result, CarbonImmutable $startedAt): ConnectionStatus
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
                    'status' => $this->failedStatus($connection, $result),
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

    private function failedStatus(IntegrationConnection $connection, ConnectionCheckResult $result): ConnectionStatus
    {
        $definition = $this->providers->get($connection->provider);

        return match (true) {
            $result->revoked => ConnectionStatus::Revoked,
            $definition?->checker === null => $connection->status,
            default => ConnectionStatus::Error,
        };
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
