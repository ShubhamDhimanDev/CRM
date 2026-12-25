<?php

namespace App\Modules\Communications\Enums;

/**
 * What became of a customer message (DES-0008 "Sending"). `skipped`: the
 * contact could not be reached.
 */
enum MessageStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Waiting',
            self::Sent => 'Sent',
            self::Failed => 'Failed',
            self::Skipped => 'Not sent',
        };
    }
}
