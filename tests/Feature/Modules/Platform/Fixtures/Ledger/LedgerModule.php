<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Ledger;

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Feature\Modules\Platform\Fixtures\FixtureModule;

/**
 * Optional, on by default; Invoicing depends on it hard, Insights guarded.
 */
class LedgerModule extends FixtureModule
{
    public static function key(): string
    {
        return 'ledger';
    }

    public static function label(): string
    {
        return 'Ledger';
    }

    public static function dependencies(): array
    {
        return ['platform' => DependencyKind::Hard];
    }
}
