<?php

namespace App\Modules\Communications\Models;

use App\Models\User;
use App\Modules\Communications\Database\Factories\MailboxFactory;
use App\Modules\Communications\Enums\MailboxStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's connected mailbox (DES-0012). Morph alias
 * `communications.mailbox`. The sign-in itself is kept by the provider's
 * adapter.
 *
 * A user has one active mailbox. One they used before, with another address,
 * stays as a disconnected row: its emails belong to it.
 *
 * `sync_cursor` is where the provider's list of changes goes on. When that is
 * lost, `catch_up_from` and `catch_up_page` say how far reading again is.
 * Nothing older than `connected_at` is ever read.
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $address
 * @property MailboxStatus $status
 * @property string|null $sync_cursor
 * @property CarbonImmutable|null $catch_up_from
 * @property string|null $catch_up_page
 * @property CarbonImmutable $connected_at
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'provider', 'address', 'status', 'sync_cursor', 'catch_up_from', 'catch_up_page', 'connected_at', 'synced_at'])]
#[UseFactory(MailboxFactory::class)]
class Mailbox extends Model
{
    /** @use HasFactory<MailboxFactory> */
    use HasFactory;

    public const string ALIAS = 'communications.mailbox';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MailboxStatus::Active;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'status' => MailboxStatus::class,
            'catch_up_from' => 'immutable_datetime',
            'connected_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
