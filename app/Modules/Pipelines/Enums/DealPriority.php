<?php

namespace App\Modules\Pipelines\Enums;

/**
 * How urgent a deal is (DES-0007 "Pipelines"); `Normal` by default.
 */
enum DealPriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Normal => 'Normal',
            self::High => 'High',
        };
    }
}
