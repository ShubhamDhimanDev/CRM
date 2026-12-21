<?php

namespace App\Modules\Automation;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

class AutomationModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'automation';
    }

    public static function label(): string
    {
        return 'Automation';
    }

    public static function description(): string
    {
        return 'Rules that run actions when something happens, with a run log of every outcome.';
    }

    public static function icon(): string
    {
        return 'workflow';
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
     * Automation is an engine (DES-0001 D4): it depends only on Platform and
     * Notifications (it sends its own `automation.rule_failed` alert,
     * DES-0001 amendment 2026-12-17) and never imports the modules that
     * register triggers, conditions and actions.
     */
    public static function dependencies(): array
    {
        return [
            'platform' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
        ];
    }
}
