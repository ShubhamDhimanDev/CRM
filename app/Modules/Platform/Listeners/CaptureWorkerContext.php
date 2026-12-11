<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Enums\AuditSource;
use App\Modules\Platform\Enums\ContextKey;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;

/**
 * Tells the audit log where work outside a web request comes from
 * (DES-0003 "Request metadata").
 *
 * A job on a worker is audited with source `queue` and, when no user started
 * it, the job name as the system actor's label; an Artisan command gives its
 * name. Runs after Laravel restores the job's Context from its payload.
 */
class CaptureWorkerContext
{
    /**
     * Jobs on the `sync` connection run inside the code that dispatched them
     * and keep that code's source.
     */
    public function handleJobProcessing(JobProcessing $event): void
    {
        if ($event->connectionName === 'sync') {
            return;
        }

        Context::addHidden([
            ContextKey::AuditSource->value => AuditSource::Queue->value,
            ContextKey::Origin->value => $event->job->resolveName(),
        ]);
    }

    public function handleCommandStarting(CommandStarting $event): void
    {
        Context::addHiddenIf(ContextKey::Origin->value, $event->command);
    }
}
