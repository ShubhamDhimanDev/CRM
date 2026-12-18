<?php

namespace App\Modules\Automation\Enums;

/**
 * Where a scheduled rule step stands (DES-0008 `scheduled_actions.status`).
 */
enum ScheduledActionStatus: string
{
    /**
     * Waiting until it is due.
     */
    case Pending = 'pending';

    /**
     * Claimed and pushed to the `automation` queue, or waiting for a retry.
     */
    case Queued = 'queued';

    /**
     * A worker is running it.
     */
    case Running = 'running';

    /**
     * The action ran.
     */
    case Done = 'done';

    /**
     * Not run: the run log row says why.
     */
    case Skipped = 'skipped';

    /**
     * Cancelled before it ran (rule switched off, subject closed).
     */
    case Cancelled = 'cancelled';

    /**
     * Every try failed.
     */
    case Failed = 'failed';
}
