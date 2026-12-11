<?php

namespace App\Modules\Platform;

use App\Modules\Platform\Contracts\ModuleDefinition;

class PlatformModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'platform';
    }

    public static function label(): string
    {
        return 'Platform';
    }

    public static function description(): string
    {
        return 'Settings, branding, roles and permissions, audit log and the shared registries every module uses.';
    }

    public static function icon(): string
    {
        return 'settings';
    }

    public static function isCore(): bool
    {
        return true;
    }

    public static function enabledByDefault(): bool
    {
        return true;
    }

    /**
     * Platform depends only on the shared kernel, never on another module.
     */
    public static function dependencies(): array
    {
        return [];
    }
}
