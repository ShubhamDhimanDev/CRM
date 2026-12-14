<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Directory;

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Feature\Modules\Platform\Fixtures\FixtureModule;

/**
 * A core module.
 */
class DirectoryModule extends FixtureModule
{
    public static function key(): string
    {
        return 'directory';
    }

    public static function label(): string
    {
        return 'Directory';
    }

    public static function isCore(): bool
    {
        return true;
    }

    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard];
    }
}
