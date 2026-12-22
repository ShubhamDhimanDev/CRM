<?php

namespace App\Modules\Platform\Enums;

/**
 * Where a CSV export run stands (DES-0007 "Import and export runs").
 */
enum ExportRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
        };
    }
}
