<?php

namespace App\Modules\Communications\Data;

/**
 * A whole email from a mailbox, as UTF-8.
 */
final readonly class FetchedEmail
{
    /**
     * @param  string|null  $html  Untrusted; shown only as DES-0012 E6 says
     * @param  list<EmailAttachment>  $attachments
     */
    public function __construct(
        public EmailEnvelope $envelope,
        public ?string $text,
        public ?string $html,
        public array $attachments = [],
    ) {}
}
