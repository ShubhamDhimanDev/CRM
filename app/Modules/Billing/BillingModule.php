<?php

namespace App\Modules\Billing;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Billing (DES-0001, DES-0011): the invoices of a deal and what is still due
 * on them.
 *
 * Optional. It hears from Scheduling that a job is done. Billing does not
 * know Payments, which depends on it.
 */
class BillingModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'billing';
    }

    public static function label(): string
    {
        return 'Billing';
    }

    public static function description(): string
    {
        return 'Invoices from won deals, with tax, balance and due date.';
    }

    public static function icon(): string
    {
        return 'receipt';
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
            'notifications' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'catalogue' => DependencyKind::Hard,
            'pipelines' => DependencyKind::Hard,
            'quotes' => DependencyKind::Hard,
            'communications' => DependencyKind::Hard,
            'scheduling' => DependencyKind::Event,
        ];
    }
}
