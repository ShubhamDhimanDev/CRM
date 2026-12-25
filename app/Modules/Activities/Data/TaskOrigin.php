<?php

namespace App\Modules\Activities\Data;

use InvalidArgumentException;

/**
 * The idempotency key of a task an automation step creates (DES-0007 K16),
 * for example `quotes.follow_up` and `quote:15:day:3`. Each key creates one
 * task ever, also after that task was deleted.
 */
final readonly class TaskOrigin
{
    public function __construct(
        public string $origin,
        public string $reference,
    ) {
        if ($origin === '' || strlen($origin) > 100 || $reference === '' || strlen($reference) > 191) {
            throw new InvalidArgumentException("The task origin [{$origin}, {$reference}] is empty or too long.");
        }
    }
}
