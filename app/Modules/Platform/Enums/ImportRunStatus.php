<?php

namespace App\Modules\Platform\Enums;

/**
 * Where a CSV import run stands (DES-0007 "Import and export runs").
 */
enum ImportRunStatus: string
{
    case Pending = 'pending';
    case Mapping = 'mapping';
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Uploaded',
            self::Mapping => 'Mapping columns',
            self::Queued => 'Queued',
            self::Running => 'Running',
            self::Completed => 'Completed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
        };
    }
}
