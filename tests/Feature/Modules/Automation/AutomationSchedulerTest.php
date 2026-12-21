<?php

use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\ScheduledAction;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * The scheduler entry whose command contains every given fragment.
 */
function scheduledEntry(string ...$fragments): ?Event
{
    return collect(app(Schedule::class)->events())->first(function (Event $event) use ($fragments): bool {
        foreach ($fragments as $fragment) {
            if (! str_contains((string) $event->command, $fragment)) {
                return false;
            }
        }

        return true;
    });
}

test('the module schedules the sweep every minute, without overlapping, on one server', function () {
    $sweep = scheduledEntry('automation:sweep');

    expect($sweep)->not->toBeNull()
        ->and($sweep->expression)->toBe('* * * * *')
        ->and($sweep->withoutOverlapping)->toBeTrue()
        ->and($sweep->expiresAt)->toBe(10)
        ->and($sweep->onOneServer)->toBeTrue();
});

test('the module schedules pruning of steps and runs daily at 03:00 UTC on one server', function () {
    $prune = scheduledEntry('model:prune', 'ScheduledAction', 'AutomationRun');

    expect($prune)->not->toBeNull()
        ->and($prune->expression)->toBe('0 3 * * *')
        ->and($prune->timezone)->toBe('UTC')
        ->and($prune->onOneServer)->toBeTrue();
});

test('finished steps and runs are pruned after 90 days; failed and waiting steps are kept', function () {
    $old = now()->subDays(91);
    $prunedSteps = collect([ScheduledActionStatus::Done, ScheduledActionStatus::Skipped, ScheduledActionStatus::Cancelled])
        ->map(fn (ScheduledActionStatus $status): ScheduledAction => ScheduledAction::factory()->create(['status' => $status, 'updated_at' => $old]));
    $keptSteps = [
        ScheduledAction::factory()->create(['status' => ScheduledActionStatus::Failed, 'updated_at' => $old]),
        ScheduledAction::factory()->create(['status' => ScheduledActionStatus::Pending, 'updated_at' => $old]),
        ScheduledAction::factory()->create(['status' => ScheduledActionStatus::Done, 'updated_at' => now()->subDays(89)]),
    ];
    $oldRun = AutomationRun::factory()->create(['scheduled_action_id' => $keptSteps[0]->id, 'ran_at' => $old]);
    $recentRun = AutomationRun::factory()->create(['scheduled_action_id' => $prunedSteps[0]->id, 'ran_at' => now()->subDays(89)]);

    $this->artisan('model:prune', ['--model' => [ScheduledAction::class, AutomationRun::class]])->assertSuccessful();

    expect(ScheduledAction::query()->orderBy('id')->pluck('id')->all())->toBe(collect($keptSteps)->pluck('id')->all())
        ->and(AutomationRun::query()->pluck('id')->all())->toBe([$recentRun->id])
        ->and($recentRun->refresh()->scheduled_action_id)->toBeNull();
    expect(AutomationRun::query()->find($oldRun->id))->toBeNull();
});
