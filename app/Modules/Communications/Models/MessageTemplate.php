<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\MessageTemplateFactory;
use App\Modules\Communications\Enums\ChannelType;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text of a customer message for one channel (DES-0008 "Templates and
 * merge fields", #53). Morph alias `communications.template`.
 *
 * `key` is a template a module registered, such as `quote_sent`. `subject`
 * is for email only; `body` is Markdown for email and plain text for SMS.
 * Both may hold merge tags. A template that is not active is not sent.
 *
 * @property int $id
 * @property string $key
 * @property ChannelType $channel
 * @property string $name
 * @property string|null $subject
 * @property string $body
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $updater
 */
#[Fillable(['key', 'channel', 'name', 'subject', 'body', 'is_active', 'archived_at', 'updated_by'])]
#[UseFactory(MessageTemplateFactory::class)]
class MessageTemplate extends Model
{
    /** @use HasFactory<MessageTemplateFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'communications.template';

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => ChannelType::class,
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
            'updated_by' => 'integer',
        ];
    }
}
