<?php

use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationSchedule;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Automation\Fixtures\AutomationFixtures;
use Tests\Feature\Modules\Automation\Fixtures\TestAction;
use Tests\Feature\Modules\Automation\Fixtures\TestRecurringTrigger;

/**
 * Registers the recurring trigger `ledger.daily_digest` (business days at
 * 09:00 local) and a rule on it running the returned action.
 */
function registerDailyDigest(): TestAction
{
    $action = new TestAction(subjectTypes: ['automation.schedule']);
    AutomationFixtures::register($action)->addRecurringTrigger(new TestRecurringTrigger);
    AutomationRule::factory()->forTrigger('ledger.daily_digest')->withSteps(['ledger.record_entry'])->create();

    return $action;
}

test('a recurring trigger gets its schedule on the first sweep and fires once when due', function () {
    $action = registerDailyDigest();
    $this->travelTo(CarbonImmutable::parse('2026-12-18T08:00:00Z'));

    $this->artisan('automation:sweep')->assertSuccessful();

    expect(AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole()->next_run_at->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($action->calls)->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-12-18T09:00:20Z'));
    $this->artisan('automation:sweep')->assertSuccessful();
    $this->artisan('automation:sweep')->assertSuccessful();

    $schedule = AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole();
    expect($action->calls)->toHaveCount(1)
        ->and($action->calls[0]['subject_id'])->toBe($schedule->id)
        ->and($action->calls[0]['context']->occurredAt->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($schedule->last_run_at?->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($schedule->next_run_at->toIso8601String())->toBe('2026-12-21T09:00:00+00:00');
});

test('occurrences missed while the scheduler was down fire once on the next sweep', function () {
    $action = registerDailyDigest();
    AutomationSchedule::factory()->forTrigger('ledger.daily_digest')->create(['next_run_at' => '2026-12-14 09:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-17T12:00:00Z'));

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toHaveCount(1)
        ->and(AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole()->next_run_at->toIso8601String())->toBe('2026-12-18T09:00:00+00:00');
});

test('a recurring trigger of a disabled module moves on without firing', function () {
    $action = registerDailyDigest();
    AutomationFixtures::storeModuleStates(['ledger' => false]);
    AutomationSchedule::factory()->forTrigger('ledger.daily_digest')->create(['next_run_at' => '2026-12-18 09:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T09:00:30Z'));

    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toBe([])
        ->and(AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole()->next_run_at->toIso8601String())->toBe('2026-12-21T09:00:00+00:00');
});

test('changing the install timezone moves the next occurrence to the new local time', function () {
    registerDailyDigest();
    $this->travelTo(CarbonImmutable::parse('2026-12-18T08:00:00Z'));
    $this->artisan('automation:sweep')->assertSuccessful();

    app(UpdateSettings::class)->handle(null, RegionalSettings::class, ['timezone' => 'Australia/Sydney']);

    expect(AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole()->next_run_at->toIso8601String())->toBe('2026-12-20T22:00:00+00:00');
});

test('an occurrence the queue refused fires on the next sweep', function () {
    $action = registerDailyDigest();
    AutomationSchedule::factory()->forTrigger('ledger.daily_digest')->create(['next_run_at' => '2026-12-18 09:00:00', 'last_run_at' => '2026-12-17 09:00:00']);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T09:00:20Z'));
    Queue::createPayloadUsing(fn (): array => throw new RuntimeException('The queue server is unreachable.'));

    $this->artisan('automation:sweep')->assertSuccessful();
    $schedule = AutomationSchedule::query()->where('trigger', 'ledger.daily_digest')->sole();
    expect($schedule->next_run_at->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($schedule->last_run_at?->toIso8601String())->toBe('2026-12-17T09:00:00+00:00');
    Queue::createPayloadUsing(null);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T09:01:20Z'));
    $this->artisan('automation:sweep')->assertSuccessful();
    $this->artisan('automation:sweep')->assertSuccessful();

    expect($action->calls)->toHaveCount(1)
        ->and($action->calls[0]['context']->occurredAt->toIso8601String())->toBe('2026-12-18T09:00:00+00:00')
        ->and($schedule->refresh()->next_run_at->toIso8601String())->toBe('2026-12-21T09:00:00+00:00');
});
