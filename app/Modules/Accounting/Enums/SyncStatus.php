<?php

namespace App\Modules\Accounting\Enums;

/**
 * How far an invoice is in the accounting system (DES-0035).
 */
enum SyncStatus: string
{
    /**
     * The system could not be reached, or a refund is still on its way.
     */
    case Waiting = 'waiting';

    case Synced = 'synced';

    /**
     * Everything the CRM can send is there; a person has to do the rest.
     */
    case Attention = 'attention';

    /**
     * The system or the settings refused it.
     */
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting',
            self::Synced => 'Sent',
            self::Attention => 'Needs a look',
            self::Failed => 'Not sent',
        };
    }

    public function isProblem(): bool
    {
        return $this === self::Attention || $this === self::Failed;
    }
}
