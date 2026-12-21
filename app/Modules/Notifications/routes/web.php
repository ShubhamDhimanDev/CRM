<?php

/*
|--------------------------------------------------------------------------
| Notifications routes
|--------------------------------------------------------------------------
|
| Loaded by NotificationsServiceProvider inside the "web" middleware group.
| Every route acts on the signed-in user's own notifications and
| preferences only (DES-0008 "Notification centre").
|
*/

use App\Modules\Notifications\Http\Controllers\NotificationController;
use App\Modules\Notifications\Http\Controllers\NotificationPreferenceController;
use App\Modules\Notifications\Http\Controllers\PushSubscriptionController;
use App\Modules\Notifications\NotificationsModule;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'module:'.NotificationsModule::key()])->group(function (): void {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.notifications.index');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.notifications.unread-count');
    Route::patch('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.notifications.read-all');
    Route::patch('notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->whereUuid('notification')
        ->name('notifications.notifications.read');

    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])->name('notifications.preferences.edit');
    Route::patch('settings/notifications', [NotificationPreferenceController::class, 'update'])->name('notifications.preferences.update');

    Route::post('settings/notifications/devices', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('notifications.push-subscriptions.store');
    Route::delete('settings/notifications/devices/{pushSubscription}', [PushSubscriptionController::class, 'destroy'])
        ->whereNumber('pushSubscription')
        ->name('notifications.push-subscriptions.destroy');
});
