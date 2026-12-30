<?php

namespace App\Modules\Accounting;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Accounting (DES-0035): sends issued invoices with their customers, credit
 * notes, payments and refunds to the client's accounting system.
 *
 * Optional, and does nothing until a system is connected and the sync is
 * switched on. It knows the system only through `Contracts\AccountingSystem`,
 * whose adapters are in Integrations.
 */
class AccountingModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'accounting';
    }

    public static function label(): string
    {
        return 'Accounting';
    }

    public static function description(): string
    {
        return 'Sends invoices, credit notes and payments to an accounting system such as Xero.';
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
            'notifications' => DependencyKind::Hard,
            'contacts' => DependencyKind::Hard,
            'billing' => DependencyKind::Hard,
            'payments' => DependencyKind::Hard,
        ];
    }
}
