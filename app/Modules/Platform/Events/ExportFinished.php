<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A queued CSV export is ready, or failed for good (TASK-0066); the run's
 * status says which. Notifications tells the requester. Carries the id only.
 */
final readonly class ExportFinished
{
    use Dispatchable;

    public function __construct(public int $exportRunId) {}
}
