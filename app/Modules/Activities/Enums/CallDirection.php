<?php

namespace App\Modules\Activities\Enums;

enum CallDirection: string
{
    case Outbound = 'outbound';
    case Inbound = 'inbound';

    public function label(): string
    {
        return match ($this) {
            self::Outbound => __('Outgoing'),
            self::Inbound => __('Incoming'),
        };
    }
}
