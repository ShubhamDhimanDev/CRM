<?php

namespace App\Modules\Communications\Data;

/**
 * A message ready to send.
 */
final readonly class RenderedMessage
{
    /**
     * @param  string|null  $subject  Email only
     * @param  string|null  $html  Email only: the whole email in the branded layout
     * @param  string  $text  The SMS, or the plain-text part of the email
     */
    public function __construct(
        public ?string $subject,
        public ?string $html,
        public string $text,
    ) {}
}
