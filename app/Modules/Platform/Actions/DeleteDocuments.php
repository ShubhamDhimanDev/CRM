<?php

namespace App\Modules\Platform\Actions;

use App\Modules\Platform\Jobs\DeleteStoredFiles;

/**
 * Deletes files of erased records from the private disk, on the queue and
 * after the current transaction, so that a rollback keeps them (DES-0013).
 */
class DeleteDocuments
{
    /**
     * @param  list<string>  $paths
     */
    public function handle(array $paths): void
    {
        if ($paths !== []) {
            DeleteStoredFiles::dispatch(array_values(array_unique($paths)));
        }
    }
}
