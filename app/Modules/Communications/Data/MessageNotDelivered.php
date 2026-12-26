<?php

namespace App\Modules\Communications\Data;

use RuntimeException;

/**
 * A message could not be handed to the mail server or the SMS provider. The
 * text is stored and shown to staff, so it never holds the server's own
 * text, which can name the account.
 */
final class MessageNotDelivered extends RuntimeException
{
    /**
     * @param  bool  $isFinal  Another try cannot help, for example with a wrong number
     */
    public function __construct(string $message, public readonly bool $isFinal = false)
    {
        parent::__construct($message);
    }
}
