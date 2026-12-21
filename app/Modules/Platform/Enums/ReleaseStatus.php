<?php

namespace App\Modules\Platform\Enums;

/**
 * The state of an install or upgrade run (DES-0006 "Version store").
 */
enum ReleaseStatus: string
{
    case Running = 'running';

    case Completed = 'completed';

    /**
     * Stopped by an error; fixed and re-run (`crm:install`) or resumed (`crm:upgrade --resume`).
     */
    case Failed = 'failed';
}
