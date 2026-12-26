<?php

namespace App\Modules\Leads;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Leads (DES-0001, DES-0007): lead sources and submissions, attribution and
 * channel rules, service areas and auto-assignment. A captured lead is a
 * deal (K1).
 *
 * Core: every inbound lead arrives here. DES-0001 also allows hard edges to
 * Automation and Communications and an event edge to Pipelines; they are
 * declared when the code that uses them lands.
 */
class LeadsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'leads';
    }

    public static function label(): string
    {
        return 'Leads';
    }

    public static function description(): string
    {
        return 'Where leads come from: website forms, ad platforms, manual entry and imports, with attribution, service areas and assignment.';
    }

    public static function icon(): string
    {
        return 'inbox';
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
            'automation' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
        ];
    }
}
