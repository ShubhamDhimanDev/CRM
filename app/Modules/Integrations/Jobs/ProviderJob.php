<?php

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Platform\Enums\QueueName;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use RuntimeException;
use Throwable;

/**
 * Base for work an adapter does at a provider in the background (DES-0004
 * "Outbound HTTP rules"): runs on `integrations`, at most
 * `REQUESTS_PER_MINUTE` jobs a minute per connection.
 *
 * It may fail five times, with growing waits between the tries. Waiting for
 * the rate limit, or as long as the provider asked, does not count as a
 * failure; after six hours the job is given up either way. When the last
 * failure is an outage, the connection goes to `error`, which alerts the
 * connection managers; the hourly health check brings it back.
 *
 * Nothing runs once the module is switched off or the connection is
 * disconnected. A connection that is not working right now counts as a
 * failed try.
 *
 * A job can run again after a crash, so a call that creates something at the
 * provider needs the provider's idempotency key. Calls go through
 * `Actions\CallProvider`.
 */
abstract class ProviderJob implements ShouldQueue
{
    use Queueable;

    /**
     * The name of the rate limiter, defined by the Integrations provider.
     */
    public const string RATE_LIMITER = 'integrations';

    public const int REQUESTS_PER_MINUTE = 120;

    private const int GIVE_UP_AFTER_HOURS = 6;

    public int $maxExceptions = 5;

    public function __construct(public int $connectionId)
    {
        $this->onQueue(QueueName::Integrations->value);
        $this->afterCommit();
    }

    /**
     * @throws IntegrationRequestFailed
     */
    abstract protected function run(IntegrationConnection $connection): void;

    /**
     * Replaces a fixed number of tries, which would also count the waits.
     */
    public function retryUntil(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours(self::GIVE_UP_AFTER_HOURS);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited(self::RATE_LIMITER)];
    }

    public function handle(ActiveConnection $connections): void
    {
        $connection = IntegrationConnection::query()->find($this->connectionId);

        if ($connection === null
            || $connection->status === ConnectionStatus::Disconnected
            || ! $connections->isSwitchedOn($connection->provider)) {
            return;
        }

        if ($connection->status !== ConnectionStatus::Active || $connection->hasUnreadableCredentials()) {
            throw new RuntimeException("The [{$connection->provider}] connection is not working.");
        }

        try {
            $this->run($connection);
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->retryAfter === null) {
                throw $exception;
            }

            $this->release($exception->retryAfter);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if (! $exception instanceof IntegrationRequestFailed || ! $exception->isOutage()) {
            return;
        }

        $connection = IntegrationConnection::query()->find($this->connectionId);

        if ($connection !== null) {
            app(RecordConnectionResult::class)->handle(
                $connection,
                ConnectionCheckResult::failed($exception->getMessage()),
                CarbonImmutable::now()->startOfSecond(),
            );
        }
    }
}
