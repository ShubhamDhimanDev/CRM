<?php

namespace App\Modules\Platform\Console\Concerns;

use App\Modules\Platform\Console\ReleaseLock;
use Closure;
use RuntimeException;

/**
 * Runs `crm:install` and `crm:upgrade` one at a time: the lock is taken
 * before the command reads the version store and held until it ends, so a
 * run found `running` in `crm_releases` is always one that died, never one
 * still at work.
 */
trait HoldsReleaseLock
{
    /**
     * @param  Closure(): int  $work
     */
    private function whileHoldingReleaseLock(Closure $work): int
    {
        $lock = $this->laravel->make(ReleaseLock::class);

        try {
            $acquired = $lock->acquire();
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }

        if (! $acquired) {
            $this->components->error('Another crm:install or crm:upgrade is running. Wait until it has finished; nothing was changed.');

            return self::FAILURE;
        }

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
