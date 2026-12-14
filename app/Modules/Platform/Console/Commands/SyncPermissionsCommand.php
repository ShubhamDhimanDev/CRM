<?php

namespace App\Modules\Platform\Console\Commands;

use App\Modules\Platform\Actions\SyncPermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Stores the permissions modules declare and the default role templates
 * (DES-0003 "Permission registry"). Safe to run any time: it only adds.
 */
#[Signature('crm:permissions:sync')]
#[Description('Create missing permissions and default role templates; never deletes')]
class SyncPermissionsCommand extends Command
{
    public function handle(SyncPermissions $syncPermissions): int
    {
        $result = $syncPermissions->handle();

        $this->components->info(sprintf(
            'Permissions created: %d. Role templates created: %d. Roles given default grants: %d.',
            count($result->createdPermissions),
            count($result->createdRoles),
            count($result->grants),
        ));

        if ($result->orphans !== []) {
            $this->components->warn('Stored permissions no module declares (kept): '.implode(', ', $result->orphans));
        }

        return self::SUCCESS;
    }
}
