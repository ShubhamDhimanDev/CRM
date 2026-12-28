<?php

use App\Models\User;
use App\Modules\Automation\Contracts\Clock;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Leads\Models\LeadAttribution;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Reporting\Automation\ReportSummaryTrigger;
use App\Modules\Reporting\Data\Settings\ReportSummarySettings;
use App\Modules\Reporting\Jobs\SendReportSummary;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'currency' => 'AUD']);
    AutomationRule::factory()->forTrigger(ReportSummaryTrigger::KEY)->withSteps(['reporting.send_summaries'])->create();
    $this->owner = userWithRole(DefaultRole::Owner);
    $this->manager = staffMember(DefaultRole::Manager);
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->mails = fn (): array => app('mailer')->getSymfonyTransport()->messages()->map(fn (SentMessage $mail) => $mail->getOriginalMessage())->values()->all();
    $this->receivers = fn (): array => array_map(fn ($mail): string => $mail->getTo()[0]->getAddress(), ($this->mails)());
});

test('nothing is sent until the email is switched on', function () {
    ($this->sweepAt)('2027-02-28T19:00:00Z');
    ($this->sweepAt)('2027-02-28T20:00:30Z');

    expect(app(Settings::class)->get(ReportSummarySettings::class)->enabled)->toBeFalse()
        ->and(($this->mails)())->toBe([]);
});

test('the owner gets the week before on Monday morning, once', function () {
    storeSettings(ReportSummarySettings::class, ['enabled' => true]);
    $source = LeadSource::factory()->create(['name' => 'Website']);
    foreach (['2027-02-21 12:59:59', '2027-02-21 13:00:00', '2027-02-28 12:59:59', '2027-02-28 13:00:00'] as $at) {
        $deal = Deal::factory()->withValue('1250.00')->create(['created_at' => $at, 'status' => 'won', 'closed_at' => $at]);
        LeadAttribution::factory()->create(['deal_id' => $deal->id, 'source_id' => $source->id]);
    }

    ($this->sweepAt)('2027-02-28T19:59:30Z');
    expect(($this->mails)())->toBe([]);
    ($this->sweepAt)('2027-02-28T20:00:30Z');
    ($this->sweepAt)('2027-02-28T20:00:30Z');

    $mail = ($this->mails)()[0];
    expect(($this->receivers)())->toBe([$this->owner->email])
        ->and($mail->getSubject())->toBe('Your report: 22 Feb 2027 - 28 Feb 2027')
        ->and($mail->getTextBody())->toContain('New leads: 2 (the period before: 1)')
        ->toContain('Won value: $2,500.00 (the period before: $1,250.00)')
        ->toContain('- Website: 2 leads, 2 won, $2,500.00')
        ->toContain('/reports/sources?period=custom&from=2027-02-22&to=2027-02-28');
});

test('it goes to the people chosen, with the deals they see, unless they lost the right or switched it off', function () {
    $quiet = staffMember(DefaultRole::Accounts);
    NotificationPreference::factory()->create(['user_id' => $quiet->id, 'type' => SendReportSummary::TYPE, 'channel' => 'mail', 'enabled' => false]);
    $technician = staffMember(DefaultRole::FieldTechnician);
    $left = tap(staffMember(DefaultRole::Admin), fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save());
    storeSettings(ReportSummarySettings::class, ['enabled' => true, 'recipients' => [$this->manager->id, $quiet->id, $technician->id, $left->id]]);
    Deal::factory()->create(['created_at' => '2027-02-25 00:00:00']);

    ($this->sweepAt)('2027-02-28T19:00:00Z');
    ($this->sweepAt)('2027-02-28T20:00:30Z');

    expect(($this->receivers)())->toBe([$this->manager->email])
        ->and(($this->mails)()[0]->getTextBody())->toContain('New leads: 0');
});

test('a late email is still about the week it was due for', function () {
    storeSettings(ReportSummarySettings::class, ['enabled' => true]);

    ($this->sweepAt)('2027-02-28T19:00:00Z');
    ($this->sweepAt)('2027-03-02T03:00:00Z');

    expect(($this->mails)()[0]->getSubject())->toBe('Your report: 22 Feb 2027 - 28 Feb 2027');
});

test('a monthly email comes on the first and is about the month before', function () {
    storeSettings(ReportSummarySettings::class, ['enabled' => true, 'frequency' => 'monthly', 'send_at' => '06:30']);

    ($this->sweepAt)('2027-02-28T19:00:00Z');
    ($this->sweepAt)('2027-02-28T19:30:30Z');

    expect(($this->mails)()[0]->getSubject())->toBe('Your report: 1 Feb 2027 - 28 Feb 2027');
});

test('when the next email is due', function (array $settings, string $after, string $next) {
    storeSettings(ReportSummarySettings::class, $settings);

    expect(app(ReportSummaryTrigger::class)->nextOccurrence(CarbonImmutable::parse($after), app(Clock::class))->toIso8601ZuluString())->toBe($next);
})->with([
    'later today' => [['weekday' => 1], '2027-02-28T19:59:59Z', '2027-02-28T20:00:00Z'],
    'at that moment, a week later' => [['weekday' => 1], '2027-02-28T20:00:00Z', '2027-03-07T20:00:00Z'],
    'Sunday' => [['weekday' => 7], '2027-02-28T20:00:00Z', '2027-03-06T20:00:00Z'],
    'after the clock went back' => [['weekday' => 1], '2027-04-01T00:00:00Z', '2027-04-04T21:00:00Z'],
    'next month' => [['frequency' => 'monthly'], '2027-02-28T20:00:00Z', '2027-03-31T20:00:00Z'],
    'next year' => [['frequency' => 'monthly'], '2026-12-15T00:00:00Z', '2026-12-31T20:00:00Z'],
]);

test('an admin switches it on for people who may see the reports', function () {
    $technician = staffMember(DefaultRole::FieldTechnician);
    $address = route('admin.settings.edit', ['reporting', 'summary']);
    $values = ['enabled' => true, 'frequency' => 'weekly', 'weekday' => 1, 'send_at' => '07:00', 'recipients' => [$this->manager->id]];

    $this->actingAs($this->manager)->get($address)->assertForbidden();
    $this->actingAs(staffMember(DefaultRole::Admin))->get($address)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reporting/admin/settings/summary')
        ->where('values.enabled', false)
        ->where('users', fn ($users): bool => $users->pluck('id')->contains($this->owner->id) && ! $users->pluck('id')->contains($technician->id)));
    $this->put(route('admin.settings.update', ['reporting', 'summary']), [...$values, 'recipients' => [999999], 'weekday' => 8])->assertSessionHasErrors(['recipients.0', 'weekday']);
    $this->put(route('admin.settings.update', ['reporting', 'summary']), $values)->assertSessionHasNoErrors();

    expect(app(Settings::class)->get(ReportSummarySettings::class)->toArray())->toBe($values);
});
