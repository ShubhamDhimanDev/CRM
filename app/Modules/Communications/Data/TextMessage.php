<?php

namespace App\Modules\Communications\Data;

/**
 * A finished text for a `Contracts\MessageChannel`.
 */
final readonly class TextMessage
{
    /**
     * @param  string  $to  A phone number in E.164 form, for example `+61400000000`
     * @param  string  $reference  The same for every try of this message, and for no other message
     */
    public function __construct(
        public string $to,
        public string $text,
        public string $reference,
    ) {}
}
