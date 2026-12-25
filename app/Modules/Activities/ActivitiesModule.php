<?php

namespace App\Modules\Activities;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Activities (DES-0001, DES-0007): timeline entries, notes, logged calls and
 * tasks.
 *
 * Core: Pipelines needs it for every deal's timeline. DES-0001 also allows
 * a hard edge to Automation; it is declared when the code that uses it lands.
 */
class ActivitiesModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'activities';
    }

    public static function label(): string
    {
        return 'Activities';
    }

    public static function description(): string
    {
        return 'The timeline of every contact and deal, notes, logged calls and tasks.';
    }

    public static function icon(): string
    {
        return 'list-checks';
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
        return ['platform' => DependencyKind::Hard, 'contacts' => DependencyKind::Hard, 'notifications' => DependencyKind::Hard];
    }
}
