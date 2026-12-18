<?php

namespace App\Modules\Notifications;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Staff notifications (DES-0001, DES-0008 "Staff notifications"): the
 * notification type registry, the channels, per-user preferences and the
 * notification centre. An engine only: modules register their own types
 * and send them with `Actions\NotifyUsers` (DES-0001 D4).
 */
class NotificationsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'notifications';
    }

    public static function label(): string
    {
        return 'Notifications';
    }

    public static function description(): string
    {
        return 'In-app, email and push alerts for staff, with each user\'s own channel preferences.';
    }

    public static function icon(): string
    {
        return 'bell';
    }

    public static function isCore(): bool
    {
        return true;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard];
    }
}
