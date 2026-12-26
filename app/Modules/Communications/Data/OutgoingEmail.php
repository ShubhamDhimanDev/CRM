<?php

namespace App\Modules\Communications\Data;

/**
 * An email to send from a mailbox.
 */
final readonly class OutgoingEmail
{
    /**
     * @param  string  $reference  Goes with the email in a header, so it can be found again
     * @param  list<EmailAddress>  $to
     * @param  list<EmailAddress>  $cc
     * @param  list<MessageAttachment>  $attachments
     * @param  string|null  $threadId  The provider's id of the conversation it answers
     * @param  string|null  $inReplyTo  The `Message-ID` it answers
     * @param  list<string>  $references  The `Message-ID`s of the conversation, oldest first
     */
    public function __construct(
        public string $reference,
        public EmailAddress $from,
        public array $to,
        public array $cc,
        public string $subject,
        public string $text,
        public string $html,
        public array $attachments = [],
        public ?string $threadId = null,
        public ?string $inReplyTo = null,
        public array $references = [],
    ) {}
}
