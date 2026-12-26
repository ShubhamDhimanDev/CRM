<?php

namespace App\Modules\Communications\Contracts;

use RuntimeException;

/**
 * A mailbox provider did not do what was asked. The message may be shown to
 * staff, so it never holds a token, an address or a reply of the provider.
 */
final class MailboxFailed extends RuntimeException
{
    /**
     * @param  bool  $canRetry  Whether the same call may work later
     * @param  bool  $isOutcomeUnknown  Whether the provider may have done it all the same: there was no clear answer
     * @param  int|null  $retryAfter  Seconds the provider asked to wait
     */
    public function __construct(
        string $message,
        public readonly bool $canRetry = false,
        public readonly bool $isOutcomeUnknown = false,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
