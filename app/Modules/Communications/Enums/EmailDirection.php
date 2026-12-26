<?php

namespace App\Modules\Communications\Enums;

/**
 * Seen from the owner of the mailbox.
 */
enum EmailDirection: string
{
    case Inbound = 'inbound';

    case Outbound = 'outbound';
}
