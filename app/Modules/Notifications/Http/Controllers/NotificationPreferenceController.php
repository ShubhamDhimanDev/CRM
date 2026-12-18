<?php

namespace App\Modules\Notifications\Http\Controllers;

use App\Models\User;
use App\Modules\Notifications\Actions\UpdateNotificationPreferences;
use App\Modules\Notifications\Http\Requests\UpdateNotificationPreferencesRequest;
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
     * The preferences page: types of enabled modules grouped by module.
     */
    public function edit(Request $request, NotificationPreferences $preferences): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/notifications', [
            'groups' => $preferences->forUser($user),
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
