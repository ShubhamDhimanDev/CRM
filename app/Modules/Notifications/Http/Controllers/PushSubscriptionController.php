<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Models\User;
use App\Modules\Notifications\Actions\SubscribePushDevice;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Http\Requests\StorePushSubscriptionRequest;
use App\Modules\Notifications\Models\PushSubscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The devices that receive the signed-in user's push notifications, managed
 * on their notification preferences page. No permission: everyone manages
 * their own.
 */
class PushSubscriptionController
{
    /**
     * Adds the browser the user is on.
     */
    public function store(StorePushSubscriptionRequest $request, SubscribePushDevice $subscribePushDevice, NotificationChannelRegistry $channels): RedirectResponse
    {
        abort_unless($channels->isAvailable(NotificationChannel::Push), 404);

        $subscribePushDevice->handle(
            $this->user($request),
            $request->string('endpoint')->toString(),
            $request->string('keys.p256dh')->toString(),
            $request->string('keys.auth')->toString(),
            $request->userAgent(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Push notifications are on for this device.')]);

        return to_route('notifications.preferences.edit');
    }

    /**
     * Removes one of the user's devices.
     */
    public function destroy(Request $request, int $pushSubscription): RedirectResponse
    {
        PushSubscription::query()
            ->where('user_id', $this->user($request)->id)
            ->findOrFail($pushSubscription)
            ->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Push notifications are off for that device.')]);

        return to_route('notifications.preferences.edit');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
