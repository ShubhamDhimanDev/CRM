<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\CustomerMessageFactory;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A message to a customer as it was sent (DES-0008 "Sending"). Morph alias
 * `communications.message`.
 *
 * `about` is the record it was written for, for example a quote, and
 * `context` the one whose timeline shows it, usually the deal. The same
 * `idempotency_key` is never sent twice. `sent_by` is null when an
 * automation sent it; `to_address` is null when the contact could not be
 * reached. `body` is the plain text and `html` the finished email. Both are
 * encrypted, because they hold the address of the customer's public link.
 *
 * `is_marketing` marks a follow-up, which customers can unsubscribe from with
 * the `link_token` in it. `opened_at` is when a mail program first loaded the
 * picture in it, which is a hint and no proof (DES-0025).
 *
 * @property int $id
 * @property string|null $idempotency_key
 * @property string|null $template_key
 * @property ChannelType $channel
 * @property int $contact_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property string|null $about_type
 * @property int|null $about_id
 * @property string|null $to_address
 * @property string|null $subject
 * @property string $body
 * @property string|null $html
 * @property list<array{path: string, name: string}>|null $attachments
 * @property MessageStatus $status
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property int|null $sent_by
 * @property string|null $link_token
 * @property bool $is_marketing
 * @property CarbonImmutable|null $opened_at
 * @property int $open_count
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at Null while the provider said nothing, and for emails without an email service
 * @property CarbonImmutable|null $bounced_at When the email came back (DES-0039)
 * @property CarbonImmutable|null $complained_at When the customer marked the email as spam
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 * @property-read Model|null $context
 * @property-read User|null $sender
 */
#[Fillable(['idempotency_key', 'template_key', 'channel', 'contact_id', 'context_type', 'context_id', 'about_type', 'about_id', 'to_address', 'subject', 'body', 'html', 'attachments', 'status', 'provider_message_id', 'error', 'sent_by', 'sent_at', 'delivered_at', 'bounced_at', 'complained_at', 'link_token', 'is_marketing', 'opened_at', 'open_count'])]
#[Hidden(['link_token'])]
#[UseFactory(CustomerMessageFactory::class)]
class CustomerMessage extends Model
{
    /** @use HasFactory<CustomerMessageFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.message';

    /**
     * The width of `error`; longer messages are cut.
     */
    public const int MAX_ERROR_LENGTH = 1000;

    /**
     * What a provider gets to name the message in its reports, the same for
     * every try.
     */
    public function reference(): string
    {
        return "message-{$this->id}";
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * The record whose timeline shows the message.
     *
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => ChannelType::class,
            'contact_id' => 'integer',
            'context_id' => 'integer',
            'about_id' => 'integer',
            'body' => 'encrypted',
            'html' => 'encrypted',
            'attachments' => 'array',
            'status' => MessageStatus::class,
            'sent_by' => 'integer',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'bounced_at' => 'immutable_datetime',
            'complained_at' => 'immutable_datetime',
            'is_marketing' => 'boolean',
            'opened_at' => 'immutable_datetime',
            'open_count' => 'integer',
        ];
    }
}
