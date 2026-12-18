<?php

namespace App\Modules\Notifications\Models;

use App\Models\User;
use App\Modules\Notifications\Database\Factories\NotificationPreferenceFactory;
use App\Modules\Notifications\Enums\NotificationChannel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's choice for one channel of one notification type (DES-0008
 * "Database schema"). Only choices that differ from the type's default are
 * stored; written only by `Actions\UpdateNotificationPreferences`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property NotificationChannel $channel
 * @property bool $enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'type', 'channel', 'enabled'])]
#[UseFactory(NotificationPreferenceFactory::class)]
class NotificationPreference extends Model
{
    /** @use HasFactory<NotificationPreferenceFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'channel' => NotificationChannel::class,
            'enabled' => 'boolean',
        ];
    }
}
