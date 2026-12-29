<?php

namespace App\Modules\Scheduling\Enums;

/**
 * What became of a service reminder (DES-0028).
 */
enum ServiceReminderStatus: string
{
    /**
     * The service is still to come.
     */
    case Open = 'open';

    /**
     * A later job was done on it.
     */
    case Done = 'done';

    /**
     * Somebody said that it is no longer needed.
     */
    case Dismissed = 'dismissed';
}
