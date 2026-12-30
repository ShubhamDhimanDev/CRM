<?php

namespace App\Modules\Leads\Enums;

enum AdConversionStatus: string
{
    case Queued = 'queued';

    case Sent = 'sent';

    case Failed = 'failed';

    /**
     * Not sent, because the switch was turned off or the contact was erased.
     */
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Waiting',
            self::Sent => 'Sent',
            self::Failed => 'Not sent',
            self::Skipped => 'Left out',
        };
    }
}
