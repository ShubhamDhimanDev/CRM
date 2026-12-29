<?php

namespace App\Modules\Reporting;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Reporting (DES-0001): figures over the records of other modules, the
 * sales dashboard, the reports with their exports and the report email. Its
 * only records are what was spent on ads.
 *
 * Optional.
 */
class ReportingModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'reporting';
    }

    public static function label(): string
    {
        return 'Reporting';
    }

    public static function description(): string
    {
        return 'The sales figures on the dashboard, reports on sales and lead sources to open, export and get by email, and what your ads cost.';
    }

    public static function icon(): string
    {
        return 'chart-column';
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
        return [
            'platform' => DependencyKind::Hard,
            'automation' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'leads' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
        ];
    }
}
