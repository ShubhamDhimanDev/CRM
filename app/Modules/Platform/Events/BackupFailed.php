<?php

namespace App\Modules\Platform\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A backup could not be made or copied off the server (TASK-0200).
 * Notifications tells the people who look after the backups.
 */
final readonly class BackupFailed
{
    use Dispatchable;

    /**
     * @param  string  $message  What went wrong, without passwords or record data
     */
    public function __construct(public string $message) {}
}
