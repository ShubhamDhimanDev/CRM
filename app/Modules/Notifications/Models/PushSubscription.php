<?php

namespace App\Modules\Notifications\Models;

use App\Models\User;
use App\Modules\Notifications\Database\Factories\PushSubscriptionFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One browser or installed app that receives a user's push notifications
 * (DES-0008 "Database schema"). Written by `Actions\SubscribePushDevice` and
 * deleted when the push service reports the device gone.
 *
 * Whoever knows the endpoint and the keys can send to the device, so they
 * are never shown or logged.
 *
 * @property int $id
 * @property int $user_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $public_key
 * @property string $auth_token
 * @property string $content_encoding
 * @property string|null $user_agent
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding', 'user_agent', 'last_used_at'])]
#[Hidden(['endpoint', 'public_key', 'auth_token'])]
#[UseFactory(PushSubscriptionFactory::class)]
class PushSubscription extends Model
{
    /** @use HasFactory<PushSubscriptionFactory> */
    use HasFactory;

    /**
     * The value of `endpoint_hash`, which finds a device by its endpoint.
     */
    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A name the user recognises, for example "Chrome on Windows".
     */
    public function label(): string
    {
        $browser = $this->firstMatch([
            'Edg' => 'Edge',
            'OPR/' => 'Opera',
            'SamsungBrowser' => 'Samsung Internet',
            'Firefox' => 'Firefox',
            'FxiOS' => 'Firefox',
            'CriOS' => 'Chrome',
            'Chrome' => 'Chrome',
            'Safari' => 'Safari',
        ]) ?? __('Browser');

        $system = $this->firstMatch([
            'iPhone' => 'iPhone',
            'iPad' => 'iPad',
            'Android' => 'Android',
            'Windows' => 'Windows',
            'Macintosh' => 'Mac',
            'CrOS' => 'ChromeOS',
            'Linux' => 'Linux',
        ]);

        return $system === null ? $browser : __(':browser on :system', ['browser' => $browser, 'system' => $system]);
    }

    /**
     * @param  array<string, string>  $names  Names keyed by the text that gives them away, the most specific first
     */
    private function firstMatch(array $names): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($this->user_agent ?? '', $needle)) {
                return $name;
            }
        }

        return null;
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
            'public_key' => 'encrypted',
            'auth_token' => 'encrypted',
            'last_used_at' => 'datetime',
        ];
    }
}
