<?php

namespace App\Modules\Communications\Enums;

/**
 * How far an email written in the CRM is. An email read from the mailbox has
 * none, or `Sent` when its owner sent it.
 */
enum EmailStatus: string
{
    case Queued = 'queued';

    case Sent = 'sent';

    case Failed = 'failed';
}
