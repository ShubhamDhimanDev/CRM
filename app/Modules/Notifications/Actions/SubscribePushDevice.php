<?php

namespace App\Modules\Notifications\Actions;

use App\Models\User;
use App\Modules\Notifications\Models\PushSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores the browser the user is on as one of their push devices (DES-0008
 * "Staff notifications"). A browser belongs to one user: subscribing it again
 * moves it to whoever does so.
 */
class SubscribePushDevice
{
    /**
     * Devices per user; the oldest one makes room for an eleventh.
     */
    public const int MAX_DEVICES = 10;

    /**
     * @param  string  $publicKey  The browser's `p256dh` key, base64url
     * @param  string  $authToken  The browser's `auth` secret, base64url
     */
    public function handle(User $user, string $endpoint, string $publicKey, string $authToken, ?string $userAgent): PushSubscription
    {
        return DB::transaction(function () use ($user, $endpoint, $publicKey, $authToken, $userAgent): PushSubscription {
            $device = PushSubscription::query()->updateOrCreate(
                ['endpoint_hash' => PushSubscription::hashOf($endpoint)],
                [
                    'user_id' => $user->id,
                    'endpoint' => $endpoint,
                    'public_key' => $publicKey,
                    'auth_token' => $authToken,
                    'content_encoding' => 'aes128gcm',
                    'user_agent' => $userAgent === null ? null : Str::substr($userAgent, 0, 255),
                ],
            );

            $surplus = PushSubscription::query()
                ->where('user_id', $user->id)
                ->whereKeyNot($device->id)
                ->orderByDesc('id')
                ->offset(self::MAX_DEVICES - 1)
                ->limit(self::MAX_DEVICES)
                ->pluck('id');

            PushSubscription::query()->whereKey($surplus->all())->delete();

            return $device;
        });
    }
}
