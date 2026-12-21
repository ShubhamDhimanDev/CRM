<?php

namespace App\Modules\Notifications\Database\Factories;

use App\Models\User;
use App\Modules\Notifications\Models\PushSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Subscribed devices for tests. The keys are the published example of
 * RFC 8291, so messages can really be encrypted for them.
 *
 * @extends Factory<PushSubscription>
 */
class PushSubscriptionFactory extends Factory
{
    public const string PUBLIC_KEY = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    public const string AUTH_TOKEN = 'BTBZMqHH6r4Tts7J_aSIgg';

    /**
     * @var class-string<PushSubscription>
     */
    protected $model = PushSubscription::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.Str::random(40),
            'endpoint_hash' => fn (array $attributes): string => PushSubscription::hashOf($attributes['endpoint']),
            'public_key' => self::PUBLIC_KEY,
            'auth_token' => self::AUTH_TOKEN,
            'content_encoding' => 'aes128gcm',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
            'last_used_at' => null,
        ];
    }
}
