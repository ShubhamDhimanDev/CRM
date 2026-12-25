<?php

namespace App\Modules\Pipelines;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Pipelines (DES-0001, DES-0007): pipelines and their stages, deals (a
 * captured lead is a deal, K1), lost reasons, the board, stage moves and
 * won, lost and reopen.
 *
 * Core: every lead lives here. DES-0001 also allows hard edges to
 * Automation, Notifications and Activities and an event edge to Activities;
 * they are declared when the code that uses them lands.
 */
class PipelinesModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'pipelines';
    }

    public static function label(): string
    {
        return 'Pipelines';
    }

    public static function description(): string
    {
        return 'Deals and the pipelines and stages they move through, from new lead to won or lost.';
    }

    public static function icon(): string
    {
        return 'kanban';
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
        return ['platform' => DependencyKind::Hard, 'contacts' => DependencyKind::Hard, 'activities' => DependencyKind::Hard];
    }
}
