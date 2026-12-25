<?php

use App\Models\User;
use App\Modules\Automation\Events\AutomationRuleFailed;
use App\Modules\Automation\Listeners\NotifyRuleFailed;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Notifications\Contracts\NotificationTypeRegistry;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Notifications\StaffNotification;
use App\Modules\Platform\Enums\DefaultRole;
use Carbon\CarbonImmutable;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/**
 * A rule whose step failed for good for a user record, with the failure's
 * run log row (its message holds SQL, as a query exception's would).
 *
 * @return array{0: AutomationRule, 1: AutomationRun}
 */
function failedRule(string $name = 'Follow up quotes'): array
{
    $rule = AutomationRule::factory()->create(['name' => $name]);
    $run = AutomationRun::factory()->for($rule, 'rule')->failed('QueryException: insert into tasks values (secret)')->create([
        'step' => 'day_1',
        'action' => 'activities.create_task',
        'subject_type' => 'platform.user',
        'subject_id' => 42,
        'ran_at' => now(),
    ]);

    return [$rule, $run];
}

/**
 * Announces the failure of the rule's run.
 */
function announceFailure(AutomationRule $rule, AutomationRun $run): void
{
    event(new AutomationRuleFailed($rule->id, 1, $run->id));
}

test('automation registers the rule-failed type with in-app and mail, mail on by default', function () {
    $type = app(NotificationTypeRegistry::class)->get('automation.rule_failed');

    expect($type)->not->toBeNull()
        ->and($type->label)->toBe('Automation rule failed')
        ->and($type->channels)->toBe([NotificationChannel::Database, NotificationChannel::Mail])
        ->and($type->defaults)->toBe([NotificationChannel::Mail])
        ->and($type->mandatory)->toBe([]);
});

test('the alert goes to active holders of the rule permission and Owners, without a subject or the error', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:15:00Z'));
    $holder = userWithPermissions(['automation.rule.update']);
    $owner = userWithRole(DefaultRole::Owner);
    $viewer = userWithPermissions(['automation.run.view']);
    $deactivated = userWithPermissions(['automation.rule.update']);
    $deactivated->forceFill(['deactivated_at' => now()])->save();
    $bystander = User::factory()->create();
    [$rule, $run] = failedRule();
    Notification::fake();

    announceFailure($rule, $run);

    Notification::assertSentTo([$holder, $owner], StaffNotification::class, fn (StaffNotification $notification): bool => $notification->typeKey === 'automation.rule_failed'
        && $notification->data['title'] === 'Automation rule failed: Follow up quotes'
        && $notification->data['body'] === 'Step "day_1" (activities.create_task) failed for platform.user #42 after its last try. The run log has the details.'
        && $notification->data['subject_type'] === null
        && $notification->data['url'] === '/admin/automation/rules');
    Notification::assertNotSentTo([$viewer, $deactivated, $bystander], StaffNotification::class);
});

test('a rule alerts at most once per UTC hour while another rule still alerts', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:05:00Z'));
    $holder = userWithPermissions(['automation.rule.update']);
    [$rule, $firstRun] = failedRule();
    [$otherRule, $otherRun] = failedRule('Remind overdue invoices');
    Notification::fake();

    announceFailure($rule, $firstRun);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T10:50:00Z'));
    announceFailure($rule, AutomationRun::factory()->for($rule, 'rule')->failed()->create(['ran_at' => now()]));
    announceFailure($otherRule, $otherRun);
    $this->travelTo(CarbonImmutable::parse('2026-12-18T11:01:00Z'));
    announceFailure($rule, AutomationRun::factory()->for($rule, 'rule')->failed()->create(['ran_at' => now()]));

    Notification::assertSentToTimes($holder, StaffNotification::class, 3);
    Notification::assertSentTo($holder, StaffNotification::class, fn (StaffNotification $notification): bool => $notification->data['title'] === 'Automation rule failed: Remind overdue invoices');
});

test('nothing is sent when the rule no longer exists', function () {
    userWithPermissions(['automation.rule.update']);
    Notification::fake();

    event(new AutomationRuleFailed(999, 1, 999));

    Notification::assertNothingSent();
});

test('the alert is queued on the automation queue', function () {
    [$rule, $run] = failedRule();
    Queue::fake([CallQueuedListener::class]);

    announceFailure($rule, $run);

    Queue::assertPushedOn('automation', CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === NotifyRuleFailed::class);
});
