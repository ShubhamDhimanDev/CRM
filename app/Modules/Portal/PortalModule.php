<?php

namespace App\Modules\Portal;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Customer portal (DES-0031, #69): customers sign in with a link sent to their
 * email address and see their quotes, invoices and bookings.
 *
 * Optional. It shows only what the modules that are switched on offer.
 */
class PortalModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'portal';
    }

    public static function label(): string
    {
        return 'Customer portal';
    }

    public static function description(): string
    {
        return 'Customers see their quotes, invoices and bookings at /portal, after signing in with a link sent to their email address.';
    }

    public static function icon(): string
    {
        return 'users';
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
            'notifications' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'quotes' => DependencyKind::Guarded,
            'scheduling' => DependencyKind::Guarded,
            'billing' => DependencyKind::Guarded,
        ];
    }
}
