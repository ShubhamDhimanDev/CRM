<?php

namespace App\Modules\Catalogue\Enums;

/**
 * Where a bulk price change stands (DES-0009 "Catalogue").
 */
enum PriceChangeStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * The statuses of a change that still has work to do.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Queued, self::Running];
    }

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
