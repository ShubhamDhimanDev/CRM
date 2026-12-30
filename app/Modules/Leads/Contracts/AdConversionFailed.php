<?php

namespace App\Modules\Leads\Contracts;

use RuntimeException;

/**
 * An ad platform did not take a conversion. The message is shown to
 * administrators, so it never holds a token, personal data or a reply.
 */
final class AdConversionFailed extends RuntimeException
{
    /**
     * @param  bool  $canRetry  Whether the same call may work later
     * @param  int|null  $retryAfter  Seconds the platform asked to wait
     */
    public function __construct(
        string $message,
        public readonly bool $canRetry = false,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}
