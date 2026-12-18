<?php

namespace App\Modules\Notifications\Models;

use App\Models\User;
use App\Modules\Notifications\Database\Factories\NotificationFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * A stored in-app notification (DES-0008 "Database schema"): Laravel's
 * `notifications` table, written by the database channel.
 *
 * `data` holds `{type_key, title, body, url, subject_type, subject_id}`
 * and is never filtered on. Read rows are pruned after 90 days and all rows
 * after 180 days (`model:prune`, scheduled by the Notifications provider).
 *
 * @property string $id
 * @property string $type
 * @property string $notifiable_type
 * @property int $notifiable_id
 * @property array{type_key?: string, title?: string, body?: string|null, url?: string|null, subject_type?: string|null, subject_id?: int|string|null} $data
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(NotificationFactory::class)]
class Notification extends DatabaseNotification
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory, MassPrunable;

    /**
     * Read notifications are kept this many days.
     */
    public const int READ_RETENTION_DAYS = 90;

    /**
     * Every notification is kept at most this many days.
     */
    public const int RETENTION_DAYS = 180;

    /**
     * The notifications of one user.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBy(Builder $query, User $user): void
    {
        $query->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey());
    }

    /**
     * Read rows older than 90 days and every row older than 180 days.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $read): Builder => $read
                ->whereNotNull('read_at')
                ->where('created_at', '<', now()->subDays(self::READ_RETENTION_DAYS)))
            ->orWhere('created_at', '<', now()->subDays(self::RETENTION_DAYS)));
    }
}
