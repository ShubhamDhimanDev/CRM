<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Models\User;
use App\Modules\Notifications\Actions\UpdateNotificationPreferences;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Http\Requests\UpdateNotificationPreferencesRequest;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Queries\NotificationPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's own notification preferences (DES-0008, TASK-0034
 * builds the page). Any signed-in user manages their own; no permission.
 */
class NotificationPreferenceController
{
    /**
     * The preferences page: types of enabled modules grouped by module, and
     * the user's push devices.
     */
    public function edit(Request $request, NotificationPreferences $preferences, NotificationChannelRegistry $channels): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/notifications', [
            'groups' => $preferences->forUser($user),
            'pushKey' => $channels->isAvailable(NotificationChannel::Push) ? config('services.web_push.public_key') : null,
            'pushDevices' => PushSubscription::query()
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->get(['id', 'endpoint_hash', 'user_agent', 'last_used_at', 'created_at'])
                ->map(fn (PushSubscription $device): array => [
                    'id' => $device->id,
                    'endpointHash' => $device->endpoint_hash,
                    'label' => $device->label(),
                    'addedAt' => $device->created_at?->toIso8601String(),
                    'lastUsedAt' => $device->last_used_at?->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Saves the user's choices.
     */
    public function update(UpdateNotificationPreferencesRequest $request, UpdateNotificationPreferences $updatePreferences): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updatePreferences->handle($user, $request->choices());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Notification preferences saved.')]);

        return to_route('notifications.preferences.edit');
    }
}
