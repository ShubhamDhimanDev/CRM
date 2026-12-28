<?php

namespace App\Modules\Platform\Console\Concerns;

use App\Modules\Platform\Console\ReleaseLock;
use Closure;

/**
 * Runs `crm:backup` and `crm:restore` one at a time on the server.
 */
trait HoldsBackupLock
{
    /**
     * @param  Closure(): int  $work
     */
    private function whileHoldingBackupLock(Closure $work): int
    {
        $lock = new ReleaseLock(storage_path('framework/cache/crm-backup.lock'));

        if (! $lock->acquire()) {
            $this->components->error('Another backup or restore is running. Wait until it has finished.');

            return self::FAILURE;
        }

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
