<?php

namespace App\Modules\Platform\Enums;

/**
 * Why a backup was made (TASK-0200).
 */
enum BackupReason: string
{
    case Daily = 'daily';
    case Manual = 'manual';
    case Deploy = 'deploy';
    case Restore = 'restore';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Daily',
            self::Manual => 'By hand',
            self::Deploy => 'Before a deploy',
            self::Restore => 'Before a restore',
        };
    }
}
