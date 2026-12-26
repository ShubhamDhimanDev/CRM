<?php

namespace App\Modules\Communications\Data;

use Carbon\CarbonImmutable;

/**
 * An email without its text: all the CRM reads of an email that turns out to
 * be none of its business (DES-0012 E3).
 */
final readonly class EmailEnvelope
{
    /**
     * @param  string  $id  The provider's id of the email
     * @param  string  $threadId  The provider's id of the conversation
     * @param  list<EmailAddress>  $to
     * @param  list<EmailAddress>  $cc
     * @param  list<EmailAddress>  $bcc
     * @param  bool  $isSent  Whether the owner of the mailbox sent it
     * @param  bool  $isIgnored  Spam, deleted, a draft or a chat
     * @param  bool  $isAutomatic  Out-of-office and similar
     * @param  string|null  $messageId  The `Message-ID` header
     * @param  string|null  $references  The `References` header
     * @param  string|null  $reference  `OutgoingEmail::$reference`, when the CRM sent it
     * @param  list<EmailAddress>  $replyTo  Where answers should go, when not to the sender
     */
    public function __construct(
        public string $id,
        public string $threadId,
        public ?EmailAddress $from,
        public array $to,
        public array $cc,
        public array $bcc,
        public ?string $subject,
        public CarbonImmutable $occurredAt,
        public bool $isSent = false,
        public bool $isIgnored = false,
        public bool $isAutomatic = false,
        public ?string $messageId = null,
        public ?string $references = null,
        public ?string $reference = null,
        public array $replyTo = [],
    ) {}

    /**
     * @return list<EmailAddress>
     */
    public function participants(): array
    {
        return array_values(array_filter([$this->from, ...$this->to, ...$this->cc, ...$this->bcc]));
    }
}
