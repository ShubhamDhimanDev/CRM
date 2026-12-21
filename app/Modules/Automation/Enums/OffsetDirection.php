<?php

namespace App\Modules\Automation\Enums;

/**
 * Whether a timed step runs before or after its anchor (DES-0008 "Offsets, timezone and business days").
 */
enum OffsetDirection: string
{
    case Before = 'before';

    case After = 'after';

    /**
     * The sign the offset value is multiplied by.
     */
    public function sign(): int
    {
        return $this === self::Before ? -1 : 1;
    }
}
