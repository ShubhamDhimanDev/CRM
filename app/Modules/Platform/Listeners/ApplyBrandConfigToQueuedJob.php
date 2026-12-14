<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Http\Middleware\ApplyBrandConfig;
use Illuminate\Queue\Events\JobProcessing;

/**
 * Applies the brand config before every queued job (DES-0002 S6), so mail
 * and notifications sent from a worker carry the current brand, and a
 * long-running worker picks up a change at its next job.
 */
class ApplyBrandConfigToQueuedJob
{
    public function __construct(private readonly ApplyBrandConfig $applyBrandConfig) {}

    /**
     * Jobs on the `sync` connection run inside the request or command that
     * dispatched them, which has applied the brand already.
     */
    public function handle(JobProcessing $event): void
    {
        if ($event->connectionName === 'sync') {
            return;
        }

        $this->applyBrandConfig->apply();
    }
}
