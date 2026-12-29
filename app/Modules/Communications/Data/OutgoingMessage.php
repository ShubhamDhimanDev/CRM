<?php

namespace App\Modules\Communications\Data;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * A templated message to send to a customer.
 */
final readonly class OutgoingMessage
{
    /**
     * @param  string  $template  The key of a registered template
     * @param  Model  $subject  What the template is about, for example the quote
     * @param  Contact  $contact  Who gets it
     * @param  Model|null  $context  Whose timeline shows it, usually the deal
     * @param  array<string, object>  $records  Merge records the subject does not give, for example `payment`
     * @param  list<MessageAttachment>  $attachments  Email only
     * @param  string|null  $idempotencyKey  The same key is never sent twice; at most 191 characters
     * @param  User|null  $sender  Null when the system sends it
     * @param  string|null  $note  What the sender wrote for this customer, as plain text; it goes above the template, in the email only
     * @param  MessageText|null  $text  The email text to use instead of the one in the template library
     */
    public function __construct(
        public string $template,
        public Model $subject,
        public Contact $contact,
        public ?Model $context = null,
        public array $records = [],
        public array $attachments = [],
        public ?string $idempotencyKey = null,
        public ?User $sender = null,
        public ?string $note = null,
        public ?MessageText $text = null,
    ) {}
}
