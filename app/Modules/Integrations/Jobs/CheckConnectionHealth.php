<?php

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Checks one connection on the `integrations` queue (DES-0004 I5,
 * "Health"): after a connect or a change of secrets or settings, from the "Check now"
 * button and from the hourly sweep. Unique per connection while it waits in
 * the queue, so a burst of clicks runs one check; once it runs, another can
 * be queued, so secrets changed meanwhile are always checked. Does nothing while Integrations is
 * switched off or when the connection is gone. Carries the id only, never
 * credentials.
 */
class CheckConnectionHealth implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * A failed check is a result, not a job failure; the next sweep retries.
     */
    public int $tries = 1;

    /**
     * Seconds the uniqueness lock lasts if the job never starts.
     */
    public int $uniqueFor = 600;

    public function __construct(public int $connectionId)
    {
        $this->onQueue(QueueName::Integrations->value);
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->connectionId;
    }

    public function handle(ModuleRegistry $modules, CheckConnection $checkConnection): void
    {
        if (! $modules->isEnabled(IntegrationsModule::key())) {
            return;
        }

        $connection = IntegrationConnection::query()->find($this->connectionId);

        if ($connection !== null) {
            $checkConnection->handle($connection);
        }
    }
}
