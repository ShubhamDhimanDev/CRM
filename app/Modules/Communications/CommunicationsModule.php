<?php

namespace App\Modules\Communications;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Communications (DES-0001, DES-0008): the message templates, the
 * messages sent to customers and the chats with them.
 *
 * Core: other modules send their emails through it.
 */
class CommunicationsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'communications';
    }

    public static function label(): string
    {
        return 'Communications';
    }

    public static function description(): string
    {
        return 'Message templates, and the emails and chats with customers.';
    }

    public static function icon(): string
    {
        return 'mail';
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
        return [
            'platform' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'automation' => DependencyKind::Hard,
        ];
    }
}
