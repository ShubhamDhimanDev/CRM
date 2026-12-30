<?php

namespace App\Modules\Communications\Enums;

/**
 * Seen from the business.
 */
enum ChatDirection: string
{
    case Inbound = 'inbound';

    case Outbound = 'outbound';
}
