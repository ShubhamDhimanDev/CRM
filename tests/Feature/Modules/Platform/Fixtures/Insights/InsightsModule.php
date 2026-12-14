<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Insights;

use App\Modules\Platform\Enums\DependencyKind;
use Tests\Feature\Modules\Platform\Fixtures\FixtureModule;

/**
 * Optional, off by default; uses Ledger guarded and listens to Invoicing's events.
 */
class InsightsModule extends FixtureModule
{
    public static function key(): string
    {
        return 'insights';
    }

    public static function label(): string
    {
        return 'Insights';
    }

    public static function enabledByDefault(): bool
    {
        return false;
    }

    public static function dependencies(): array
    {
        return [
            'platform' => DependencyKind::Hard,
            'ledger' => DependencyKind::Guarded,
            'invoicing' => DependencyKind::Event,
        ];
    }
}
