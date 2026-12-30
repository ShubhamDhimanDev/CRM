<?php

namespace App\Modules\Communications\Models;

use App\Modules\Communications\Database\Factories\ChatFactory;
use App\Modules\Contacts\Models\Contact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * The conversation with one customer in a messaging app (DES-0036, #11).
 * Morph alias `communications.chat`.
 *
 * `channel` is the key of the provider, such as `whatsapp`, and `account_id`
 * the business's own number there. The customer is `customer_id`, the id the
 * app gives them, or `phone` in E.164, or both. `context` is the record the
 * chat is about, usually a deal. `done_at` is set while nobody has to answer;
 * the next message of the customer opens the chat again. `lead_captured_at`
 * is when the chat last brought in a lead.
 *
 * @property int $id
 * @property string $channel
 * @property string $account_id
 * @property string|null $customer_id
 * @property string|null $phone
 * @property string|null $profile_name
 * @property int $contact_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property int $unread_count
 * @property CarbonImmutable $last_message_at
 * @property CarbonImmutable|null $last_inbound_at
 * @property CarbonImmutable|null $done_at
 * @property CarbonImmutable|null $lead_captured_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Contact $contact
 * @property-read Model|null $context
 * @property-read ChatMessage|null $latestMessage
 */
#[Fillable(['channel', 'account_id', 'customer_id', 'phone', 'profile_name', 'contact_id', 'context_type', 'context_id', 'unread_count', 'last_message_at', 'last_inbound_at', 'done_at', 'lead_captured_at'])]
#[UseFactory(ChatFactory::class)]
class Chat extends Model
{
    /** @use HasFactory<ChatFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.chat';

    /**
     * Reading and answering the chats of the contacts a user can see.
     */
    public const string PERMISSION = 'communications.chat.use';

    /**
     * How long after the customer's last message any text may be sent.
     */
    public const int WINDOW_HOURS = 24;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['unread_count' => 0];

    /**
     * Until when any text may be sent; null when the customer has to write
     * first or a template is needed.
     */
    public function windowEndsAt(): ?CarbonImmutable
    {
        $end = $this->last_inbound_at?->addHours(self::WINDOW_HOURS);

        return $end?->isFuture() === true ? $end : null;
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<ChatMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * @return HasOne<ChatMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'context_id' => 'integer',
            'unread_count' => 'integer',
            'last_message_at' => 'immutable_datetime',
            'last_inbound_at' => 'immutable_datetime',
            'done_at' => 'immutable_datetime',
            'lead_captured_at' => 'immutable_datetime',
        ];
    }
}
