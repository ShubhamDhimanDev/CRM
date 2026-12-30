<?php

namespace App\Modules\Accounting\Contracts;

use RuntimeException;

/**
 * No clear answer, too many calls, or the sign-in no longer works: the same
 * call may work later. It is not known whether anything was created. The
 * message is for staff.
 */
final class AccountingUnavailable extends RuntimeException
{
    /**
     * @param  int|null  $retryAfter  Seconds the system asked to wait
     */
    public function __construct(string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }
}
