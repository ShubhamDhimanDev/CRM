<?php

namespace App\Modules\Communications\Enums;

/**
 * Where a campaign stands (DES-0033). Only a draft can be changed or deleted.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';

    case Scheduled = 'scheduled';

    case Sending = 'sending';

    case Paused = 'paused';

    case Sent = 'sent';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Scheduled',
            self::Sending => 'Sending',
            self::Paused => 'Paused',
            self::Sent => 'Sent',
        };
    }
}
