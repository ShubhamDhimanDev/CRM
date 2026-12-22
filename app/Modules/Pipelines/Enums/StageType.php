<?php

namespace App\Modules\Pipelines\Enums;

/**
 * What reaching a stage means (DES-0007 "Pipelines"). A pipeline has at
 * least one open stage and exactly one won and one lost stage, which always
 * sort last (rules kept by Pipelines' Actions).
 */
enum StageType: string
{
    case Open = 'open';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Won => 'Won',
            self::Lost => 'Lost',
        };
    }

    /**
     * The status a deal in a stage of this type has (K4).
     */
    public function dealStatus(): DealStatus
    {
        return match ($this) {
            self::Open => DealStatus::Open,
            self::Won => DealStatus::Won,
            self::Lost => DealStatus::Lost,
        };
    }
}
