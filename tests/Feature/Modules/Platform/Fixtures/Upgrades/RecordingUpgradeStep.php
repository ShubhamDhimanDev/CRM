<?php

namespace Tests\Feature\Modules\Platform\Fixtures\Upgrades;

use App\Modules\Platform\Contracts\UpgradeStep;

/**
 * An upgrade step that counts how often it ran.
 */
final class RecordingUpgradeStep implements UpgradeStep
{
    public static int $runs = 0;

    public function key(): string
    {
        return 'testing.1.1.0.backfill_labels';
    }

    public function version(): string
    {
        return '1.1.0';
    }

    public function handle(): void
    {
        self::$runs++;
    }
}
