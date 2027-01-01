<?php

namespace App\Modules\Payments;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Payments (DES-0001, DES-0011): payments on invoices, by hand or through a
 * payment gateway, and refunds made at the gateway.
 *
 * Optional. The gateways themselves are adapters of Integrations, which
 * Payments does not know (DES-0004 I1). DES-0001 also allows hard edges to
 * Automation and Contacts; they are declared when the code that uses them
 * lands.
 */
class PaymentsModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'payments';
    }

    public static function label(): string
    {
        return 'Payments';
    }

    public static function description(): string
    {
        return 'Payments on invoices, entered by hand, made online or taken with a card reader.';
    }

    public static function icon(): string
    {
        return 'credit-card';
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
            'billing' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'activities' => DependencyKind::Hard,
            'notifications' => DependencyKind::Hard,
        ];
    }
}
