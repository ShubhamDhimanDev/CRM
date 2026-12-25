<?php

namespace App\Modules\Automation\Contracts;

use Carbon\CarbonImmutable;

/**
 * A trigger that fires on a schedule rather than on an event (DES-0008 N8,
 * "Automation registry"), for example the daily agenda on business days at
 * the configured time. Registered by the owning module with
 * `AutomationRegistry::addRecurringTrigger()`.
 *
 * Automation keeps one `automation_schedules` row per recurring trigger
 * with its next occurrence (UTC); `automation:sweep` fires it once when it
 * is due, even after a missed minute. The subject of its rules' steps is
 * that row (morph alias `automation.schedule`), and its only anchor is the
 * occurrence time (`trigger`).
 */
interface RecurringTrigger
{
    /**
     * The trigger key, `<module-key>.<snake_case>`, for example `activities.daily_agenda`.
     */
    public function key(): string;

    /**
     * When it fires, for administrators, for example `Every business day`.
     */
    public function label(): string;

    /**
     * The key of the module that owns the trigger; it does not fire while that module is disabled.
     */
    public function module(): string;

    /**
     * The first occurrence strictly after the given instant, in UTC. Reads
     * its own settings (for example the send time) and plans in the install
     * timezone through the clock.
     */
    public function nextOccurrence(CarbonImmutable $after, Clock $clock): CarbonImmutable;
}
