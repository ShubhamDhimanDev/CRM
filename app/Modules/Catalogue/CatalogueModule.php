<?php

namespace App\Modules\Catalogue;

use App\Modules\Platform\Contracts\ModuleDefinition;
use App\Modules\Platform\Enums\DependencyKind;

/**
 * Catalogue (DES-0001, DES-0009): the products and services a business
 * sells, bulk price changes, and the calculator for totals and tax that
 * Quotes and Billing use.
 *
 * Optional: an install that only tracks leads runs without it. Quotes and
 * Billing depend on it. Tax rates are Platform settings (DES-0002 P2).
 */
class CatalogueModule implements ModuleDefinition
{
    public static function key(): string
    {
        return 'catalogue';
    }

    public static function label(): string
    {
        return 'Catalogue';
    }

    public static function description(): string
    {
        return 'Products and services with prices, tax rate and custom details, and the calculator for totals and tax.';
    }

    public static function icon(): string
    {
        return 'package';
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
        ];
    }
}
