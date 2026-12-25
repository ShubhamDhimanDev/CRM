<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\Lists\ListState;
use App\Modules\Platform\Enums\ExportRunStatus;
use App\Modules\Platform\Jobs\RunListExport;
use App\Modules\Platform\Models\ExportRun;
use Illuminate\Support\Facades\DB;

/**
 * Has a worker write the CSV file of a list (DES-0007 "Exporters"). The run
 * keeps the list's state, so the file has what the user saw. The caller
 * checks that the user may export the list.
 */
class QueueListExport
{
    public function handle(User $user, string $listKey, ListState $state): ExportRun
    {
        return DB::transaction(function () use ($user, $listKey, $state): ExportRun {
            $run = ExportRun::query()->create([
                'exporter' => $listKey,
                'status' => ExportRunStatus::Queued,
                ...$state->toArray(),
                'requested_by' => $user->id,
            ]);

            RunListExport::dispatch($run->id);

            return $run;
        });
    }
}
