<?php

namespace App\Modules\Assistant;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Assistant (DES-0014): lets a user's Claude work in the admin panel over
 * MCP, with that user's own permissions.
 *
 * Optional. It knows the pages of other modules by route name only, so it
 * depends on none of them.
 */
class AssistantModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'assistant';
    }

    public static function label(): string
    {
        return 'Claude';
    }

    public static function description(): string
    {
        return 'Lets administrators connect Claude and have it read and change the admin settings for them.';
    }

    public static function icon(): string
    {
        return 'bot';
    }

    public static function isCore(): bool
    {
        return false;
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
