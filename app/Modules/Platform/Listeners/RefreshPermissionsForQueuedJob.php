<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Platform\Actions\RefreshAuthorization;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Queue\Events\JobProcessing;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keeps a long-running worker's permission checks current (REV-0006 finding 2).
 *
 * Spatie's registrar is a singleton that keeps the permission map it loaded
 * for the life of the process. Before every queued job this listener reads
 * the authorization version (one cache read); when another process has
 * changed roles or grants since this worker last loaded the map
 * (`RefreshAuthorization` forgets the shared cache, then bumps the version),
 * it drops the in-memory map, so the job's checks load the current one.
 *
 * A singleton, so the last loaded version is remembered for the process.
 */
#[Singleton]
class RefreshPermissionsForQueuedJob
{
    private ?int $loadedVersion = null;

    public function __construct(
        private readonly RefreshAuthorization $refreshAuthorization,
        private readonly PermissionRegistrar $permissionRegistrar,
    ) {}

    /**
     * Jobs on the `sync` connection run inside the request or command that
     * dispatched them, which shares its permission map with that process.
     */
    public function handle(JobProcessing $event): void
    {
        if ($event->connectionName === 'sync') {
            return;
        }

        $version = $this->refreshAuthorization->version();

        if ($version === $this->loadedVersion) {
            return;
        }

        $this->permissionRegistrar->clearPermissionsCollection();
        $this->loadedVersion = $version;
    }
}
