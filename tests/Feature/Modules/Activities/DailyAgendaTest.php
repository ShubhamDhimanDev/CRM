<?php

use App\Models\User;
use App\Modules\Activities\Data\Settings\AgendaSettings;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\Task;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Carbon\CarbonImmutable;
use Symfony\Component\Mailer\SentMessage;

beforeEach(function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney']);
    storeSettings(AgendaSettings::class, ['enabled' => true, 'send_at' => '07:00']);
    AutomationRule::factory()->forTrigger('activities.daily_agenda')->withSteps(['activities.send_daily_agendas'])->create();
    $this->user = staffMember(DefaultRole::Agent);
    $this->sweepAt = function (string $utc): void {
        $this->travelTo(CarbonImmutable::parse($utc));
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->mails = fn (): array => app('mailer')->getSymfonyTransport()->messages()
        ->map(fn (SentMessage $mail): string => $mail->getOriginalMessage()->getTo()[0]->getAddress())->values()->all();
});

test('the agenda comes once at its hour, to people with tasks for the day', function (string $before, string $due, string $task) {
    Task::factory()->ownedBy($this->user)->create(['due_at' => $task]);
    Task::factory()->ownedBy(tap(staffMember(DefaultRole::Agent), fn (User $user) => $user->forceFill(['deactivated_at' => now()])->save()))->create(['due_at' => $task]);
    Task::factory()->ownedBy(staffMember(DefaultRole::Agent))->create(['due_at' => CarbonImmutable::parse($task)->addDays(3)]);

    ($this->sweepAt)($before);
    expect(($this->mails)())->toBe([]);

    ($this->sweepAt)($due);
    ($this->sweepAt)($due);
    expect(($this->mails)())->toBe([$this->user->email]);
})->with([
    'a Tuesday' => ['2027-02-01T19:59:30Z', '2027-02-01T20:00:30Z', '2027-02-02 03:00:00'],
    'the Monday after the clock went back' => ['2027-04-04T20:59:30Z', '2027-04-04T21:00:30Z', '2027-04-05 03:00:00'],
    'the Monday after the clock went forward' => ['2027-10-03T19:59:30Z', '2027-10-03T20:00:30Z', '2027-10-04 03:00:00'],
]);

test('there is no agenda at the weekend', function () {
    Task::factory()->ownedBy($this->user)->create(['due_at' => '2027-02-06 03:00:00']);

    ($this->sweepAt)('2027-02-05T19:00:00Z');
    ($this->sweepAt)('2027-02-05T20:00:30Z');
    ($this->sweepAt)('2027-02-06T20:00:30Z');

    expect(($this->mails)())->toBe([]);
});

test('no entry of the same moment is skipped between pages of a timeline', function () {
    $contact = Contact::factory()->create();
    $this->freezeSecond();
    Activity::factory()->count(60)->on($contact)->create(['occurred_at' => now()]);
    $this->actingAs(adminUser());
    $url = route('activities.timeline.index', [Contact::ALIAS, $contact->id]);

    $first = $this->getJson($url)->assertOk()->json();
    $second = $this->getJson($url.'?cursor='.$first['next_cursor'])->assertOk()->json();

    expect(array_unique([...array_column($first['data'], 'id'), ...array_column($second['data'], 'id')]))->toHaveCount(60)
        ->and($second['next_cursor'])->toBeNull();
});
