<?php

namespace App\Modules\Communications\Enums;

/**
 * Whether a mailbox is read and written from (DES-0012).
 */
enum MailboxStatus: string
{
    case Active = 'active';

    case Disconnected = 'disconnected';
}
