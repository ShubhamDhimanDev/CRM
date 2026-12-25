<?php

namespace Tests\Feature\Modules\Automation\Fixtures;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Contracts\RecurringTrigger;
use Carbon\CarbonImmutable;

/**
 * A test recurring trigger: every business day at a local time.
 */
final class TestRecurringTrigger implements RecurringTrigger
{
    public function __construct(
        private readonly string $key = 'ledger.daily_digest',
        private readonly string $module = 'ledger',
        public string $time = '09:00',
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return 'Every business day';
    }

    public function module(): string
    {
        return $this->module;
    }

    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable
    {
        $date = $clock->localDate($after);

        while (true) {
            $candidate = $clock->atLocalTime($date, $this->time);

            if ($candidate->greaterThan($after) && $clock->isBusinessDay($date)) {
                return $candidate;
            }

            $date = $clock->addDays($date, 1);
        }
    }
}
