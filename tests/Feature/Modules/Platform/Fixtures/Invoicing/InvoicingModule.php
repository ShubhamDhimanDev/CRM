<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Invoicing;

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Feature\Modules\Platform\Fixtures\FixtureModule;

/**
 * Optional, on by default, depends on Ledger hard.
 */
class InvoicingModule extends FixtureModule
{
    public static function key(): string
    {
        return 'invoicing';
    }

    public static function label(): string
    {
        return 'Invoicing';
    }

    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard, 'ledger' => DependencyKind::Hard];
    }
}
