<?php

namespace App\Modules\Communications\Enums;

/**
 * How far a message written in the CRM is. One the customer wrote has none.
 */
enum ChatMessageStatus: string
{
    case Queued = 'queued';

    case Sent = 'sent';

    case Delivered = 'delivered';

    case Read = 'read';

    case Failed = 'failed';

    /**
     * Reports of the provider can come in any order, so only a later one
     * counts. A message given up without a clear answer may turn out to have
     * been sent after all.
     */
    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Failed => $next !== self::Queued && $next !== self::Failed,
            self::Queued => $next !== self::Queued,
            self::Sent => in_array($next, [self::Delivered, self::Read, self::Failed], true),
            self::Delivered => $next === self::Read,
            self::Read => false,
        };
    }
}
