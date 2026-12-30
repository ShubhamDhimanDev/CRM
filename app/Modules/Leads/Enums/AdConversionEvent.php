<?php

namespace App\Modules\Leads\Enums;

/**
 * What an ad platform is told about a deal that came from one of its ads
 * (DES-0036, #10).
 */
enum AdConversionEvent: string
{
    case Lead = 'lead';

    case Qualified = 'qualified';

    case Purchase = 'purchase';

    public function label(): string
    {
        return match ($this) {
            self::Lead => 'New lead',
            self::Qualified => 'Qualified',
            self::Purchase => 'Won',
        };
    }
}
