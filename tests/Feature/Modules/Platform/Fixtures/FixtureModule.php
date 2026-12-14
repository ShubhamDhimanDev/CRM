<?php

namespace Tests\Feature\Modules\Platform\Fixtures;

use App\Modules\Platform\Contracts\ModuleDefinition;

/**
 * Defaults for the module definitions the module tests register: an
 * optional module, enabled by default, with no dependencies.
 */
abstract class FixtureModule implements ModuleDefinition
{
    public static function description(): string
    {
        return 'A module used by the module registry tests.';
    }

    public static function icon(): string
    {
        return 'box';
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
        return [];
    }
}
