<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A CSV import was completed, failed or was cancelled (TASK-0065); the run's
 * status says which. Notifications tells the user who started it. Carries
 * the id only.
 */
final readonly class ImportFinished
{
    use Dispatchable;

    public function __construct(public int $importRunId) {}
}
