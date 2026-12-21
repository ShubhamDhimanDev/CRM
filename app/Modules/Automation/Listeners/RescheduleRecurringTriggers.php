<?php

namespace App\Modules\Automation\Listeners;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Platform\Enums\QueueName;
use App\Modules\Platform\Events\SettingsUpdated;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Recomputes the next occurrence of every recurring trigger after a
 * settings change (DES-0008 "Timezone change"): the install timezone, the
 * business days or a trigger's own setting (for example the agenda time)
 * may have moved it. Pending steps keep their UTC time.
 *
 * Queued on `automation` after commit. Only occurrences still in the
 * future are moved, with a conditional update, so an occurrence that is
 * due is still fired by the next sweep.
 */
class RescheduleRecurringTriggers implements ShouldQueueAfterCommit
{
    use InteractsWithQueue;

    public function __construct(
        private readonly AutomationRegistry $registry,
        private readonly Clock $clock,
    ) {}

    public function viaQueue(): string
    {
        return QueueName::Automation->value;
    }

    public function handle(SettingsUpdated $event): void
    {
        $now = CarbonImmutable::now('UTC');

        foreach (AutomationSchedule::query()->where('next_run_at', '>', $now)->get() as $schedule) {
            $trigger = $this->registry->recurringTrigger($schedule->trigger);

            if ($trigger === null) {
                continue;
            }

            try {
                $next = $trigger->nextOccurrence($now, $this->clock)->utc();
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            AutomationSchedule::query()
                ->whereKey($schedule->id)
                ->where('next_run_at', $schedule->next_run_at)
                ->update(['next_run_at' => $next, 'updated_at' => $now]);
        }
    }
}
