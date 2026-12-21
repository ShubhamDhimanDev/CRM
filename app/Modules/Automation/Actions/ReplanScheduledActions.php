<?php

namespace App\Modules\Automation\Actions;

use App\Modules\Automation\Contracts\AutomationRegistry;
use App\Modules\Automation\Data\TriggerSubject;
use App\Modules\Automation\Jobs\EvaluateTrigger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Plans again the steps of a trigger's rules that are relative to a
 * declared anchor, after the subject's anchor time changed (DES-0008
 * "Cancelling and re-planning", DES-0010 amendment): for example
 * Scheduling on `BookingRescheduled` for `scheduling.booking_created`
 * (anchor `booking.starts_at`). Steps relative to the trigger time are not
 * repeated.
 *
 * The planning runs on the `automation` queue after the caller's
 * transaction commits (`EvaluateTrigger` in re-plan mode): pending steps
 * of the old anchor time are cancelled, steps of the new time are planned,
 * and a step whose anchor time did not change is kept as it is. Until then
 * the action's run-time guard stops a reminder for the old time (N5).
 */
class ReplanScheduledActions
{
    public function __construct(private readonly AutomationRegistry $registry) {}

    /**
     * @param  Model  $subject  The record whose anchor time changed; it needs a morph alias
     * @param  string  $triggerKey  The registered event trigger whose rules planned the steps
     *
     * @throws InvalidArgumentException when the trigger is not a registered event trigger
     */
    public function handle(Model $subject, string $triggerKey): void
    {
        if ($this->registry->trigger($triggerKey) === null) {
            throw new InvalidArgumentException("Trigger [{$triggerKey}] is not a registered event trigger.");
        }

        EvaluateTrigger::dispatch(
            $triggerKey,
            TriggerSubject::of($subject),
            (string) Str::uuid(),
            CarbonImmutable::now('UTC'),
            true,
        );
    }
}
