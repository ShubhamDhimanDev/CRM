<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\ChatMessageFactory;
use App\Modules\Communications\Enums\ChatDirection;
use App\Modules\Communications\Enums\ChatMessageKind;
use App\Modules\Communications\Enums\ChatMessageStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message of a chat (DES-0036). Morph alias `communications.chat_message`.
 *
 * What people wrote, sent and clicked on is encrypted. `file` is what came
 * with it: `path` is set once the CRM has its own copy, and `problem` when it
 * could not get one. `ad` is the ad the customer opened the chat from.
 * `template` is what to send of an approved template. `attempted_at` is
 * written before the provider is asked, so that a message without an answer
 * is not sent twice.
 *
 * @property int $id
 * @property int $chat_id
 * @property ChatDirection $direction
 * @property ChatMessageKind $kind
 * @property string|null $provider_message_id
 * @property string|null $text
 * @property array{id: string, name: string|null, type: string, size?: int, path?: string, problem?: string}|null $file
 * @property array<string, string>|null $ad
 * @property array{name: string, language: string, values: list<string>}|null $template
 * @property ChatMessageStatus|null $status
 * @property string|null $error
 * @property string|null $idempotency_key
 * @property int|null $sent_by
 * @property CarbonImmutable|null $attempted_at
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Chat $chat
 * @property-read User|null $sender
 */
#[Fillable(['chat_id', 'direction', 'kind', 'provider_message_id', 'text', 'file', 'ad', 'template', 'status', 'error', 'idempotency_key', 'sent_by', 'attempted_at', 'occurred_at'])]
#[UseFactory(ChatMessageFactory::class)]
class ChatMessage extends Model
{
    /** @use HasFactory<ChatMessageFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.chat_message';

    public const int ERROR_MAX = 1000;

    /**
     * The longest text any of the apps takes; each has its own limit too.
     */
    public const int TEXT_MAX = 4096;

    /**
     * Pictures a browser shows itself, and how their files end. Every other
     * file of a customer can only be downloaded.
     */
    public const array PICTURES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * @return BelongsTo<Chat, $this>
     */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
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
            'chat_id' => 'integer',
            'direction' => ChatDirection::class,
            'kind' => ChatMessageKind::class,
            'text' => 'encrypted',
            'file' => 'encrypted:array',
            'ad' => 'encrypted:array',
            'template' => 'encrypted:array',
            'status' => ChatMessageStatus::class,
            'sent_by' => 'integer',
            'attempted_at' => 'immutable_datetime',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
