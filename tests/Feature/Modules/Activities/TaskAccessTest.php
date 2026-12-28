<?php

use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Models\Activity;
use App\Modules\Activities\Models\Task;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->office = salesOffice();
    $task = fn (string $owner, string $team): Task => Task::factory()->ownedBy($this->office[$owner], $this->office[$team])->create();
    $this->tasks = [
        'agent' => $task('agent', 'sales'),
        'colleague' => $task('colleague', 'sales'),
        'outsider' => $task('outsider', 'service'),
        'technician' => $task('technician', 'service'),
    ];
    $this->form = fn (array $values = []): array => ['title' => 'Call back', 'type' => 'call', 'owner_id' => $this->office['agent']->id, ...$values];
});

test('the list and the pages of tasks show a role only its tasks', function (string $viewer, array $visible) {
    $expected = collect($visible)->map(fn (string $key): int => $this->tasks[$key]->id)->sort()->values()->all();

    $this->actingAs($this->office[$viewer])->get(route('activities.tasks.all'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows.data', fn ($rows): bool => collect($rows)->pluck('id')->sort()->values()->all() === $expected));

    foreach ($this->tasks as $key => $task) {
        $this->getJson(route('activities.tasks.show', $task))->assertStatus(in_array($key, $visible, true) ? 200 : 403);
    }
})->with([
    'an admin sees all' => ['admin', ['agent', 'colleague', 'outsider', 'technician']],
    'a manager sees the team' => ['manager', ['agent', 'colleague']],
    'an agent sees their own' => ['agent', ['agent']],
    'a field technician sees their own' => ['technician', ['technician']],
    'accounts sees their own' => ['accounts', []],
]);

test('nobody changes a task outside their access', function (string $user, string $task) {
    $task = $this->tasks[$task];
    $this->actingAs($this->office[$user]);

    $this->put(route('activities.tasks.update', $task), ($this->form)())->assertForbidden();
    $this->post(route('activities.tasks.complete', $task))->assertForbidden();
    $this->post(route('activities.tasks.cancel', $task))->assertForbidden();
    $this->delete(route('activities.tasks.destroy', $task))->assertForbidden();

    expect($task->refresh()->status)->toBe(TaskStatus::Open);
})->with([
    'an agent and a colleague' => ['agent', 'colleague'],
    'a manager and another team' => ['manager', 'outsider'],
    'accounts' => ['accounts', 'agent'],
]);

test('who a task is for may complete it without the right to change it', function () {
    $task = $this->tasks['technician'];
    $this->actingAs($this->office['technician']);

    $this->put(route('activities.tasks.update', $task), ($this->form)())->assertForbidden();
    $this->post(route('activities.tasks.complete', $task))->assertSessionHasNoErrors()->assertRedirect();

    expect($task->refresh()->status)->toBe(TaskStatus::Completed)
        ->and($task->completed_by)->toBe($this->office['technician']->id);
    $this->post(route('activities.tasks.complete', $task))->assertSessionHasErrors();
});

test('an agent who gives a colleague a task keeps seeing it, and the colleague is told', function () {
    $this->actingAs($this->office['agent'])->post(route('activities.tasks.store'), ($this->form)(['owner_id' => $this->office['colleague']->id]))->assertSessionHasNoErrors();

    $task = Task::query()->where('title', 'Call back')->sole();
    $this->getJson(route('activities.tasks.show', $task))->assertOk();
    expect($task->created_by)->toBe($this->office['agent']->id)
        ->and(DatabaseNotification::query()->pluck('notifiable_id')->unique()->all())->not->toContain($this->office['agent']->id);
});

test('a task cannot be put on a record the user does not see', function () {
    $deal = Deal::factory()->ownedBy($this->office['outsider'], $this->office['service'])->create();

    $this->actingAs($this->office['agent'])
        ->post(route('activities.tasks.store'), ($this->form)(['context_type' => Deal::ALIAS, 'context_id' => $deal->id]))
        ->assertSessionHasErrors();

    expect(Task::query()->where('title', 'Call back')->exists())->toBeFalse();
});

test('a role that may not create tasks is refused', function (string $role) {
    $this->actingAs($this->office[$role])->post(route('activities.tasks.store'), ($this->form)())->assertForbidden();
})->with(['accounts', 'technician']);

test('a due time is that of the install, also around a clock change', function (string $date, ?string $time, string $utc) {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney']);

    $this->actingAs($this->office['agent'])->post(route('activities.tasks.store'), ($this->form)(['due_date' => $date, 'due_time' => $time]))->assertSessionHasNoErrors();

    $task = Task::query()->where('title', 'Call back')->sole();
    expect($task->due_at?->toIso8601String())->toBe($utc)->and($task->due_has_time)->toBe($time !== null);
})->with([
    'winter time' => ['2027-07-01', '09:00', '2027-06-30T23:00:00+00:00'],
    'summer time' => ['2027-01-15', '09:00', '2027-01-14T22:00:00+00:00'],
    'the day the clock goes forward, without a time' => ['2027-10-03', null, '2027-10-03T12:59:59+00:00'],
    'the day the clock goes back, without a time' => ['2027-04-04', null, '2027-04-04T13:59:59+00:00'],
    'a time the clock skips' => ['2027-10-03', '02:30', '2027-10-02T16:30:00+00:00'],
]);

test('my tasks are grouped by the day of the install', function () {
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney']);
    // 08:00 on Tuesday in Sydney, still Monday in UTC.
    $this->travelTo(CarbonImmutable::parse('2027-01-11T21:00:00Z'));
    Task::query()->delete();
    $at = fn (?string $utc): int => Task::factory()->ownedBy($this->office['agent'])->create(['due_at' => $utc])->id;
    $expected = [
        'overdue' => [$at('2027-01-11 20:59:59')],
        'today' => [$at('2027-01-11 21:00:01'), $at('2027-01-12 12:59:59')],
        'upcoming' => [$at('2027-01-12 13:00:00')],
        'undated' => [$at(null)],
    ];

    $this->actingAs($this->office['agent'])->get(route('activities.tasks.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('groups', fn ($groups): bool => collect($groups)->mapWithKeys(fn ($group): array => [$group['key'] => array_column($group['tasks'], 'id')])->all() === $expected));
});

test('the timeline of a record is only for those who see it', function (string $viewer, int $status) {
    $deal = Deal::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->actingAs($this->office[$viewer]);

    $this->getJson(route('activities.timeline.index', [Deal::ALIAS, $deal->id]))->assertStatus($status);
    $this->getJson(route('activities.timeline.tasks.index', [Deal::ALIAS, $deal->id]))->assertStatus($status);
    $this->post(route('activities.timeline.notes.store', [Deal::ALIAS, $deal->id]), ['body' => 'Hello'])->assertStatus($status === 200 ? 302 : 403);

    expect(Activity::query()->where('type', 'activities.note')->count())->toBe($status === 200 ? 1 : 0);
})->with([['agent', 200], ['manager', 200], ['accounts', 200], ['colleague', 403], ['outsider', 403], ['technician', 403]]);

test('a note is changed by its writer or an admin only', function () {
    $contact = Contact::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->actingAs($this->office['agent'])->post(route('activities.timeline.notes.store', [Contact::ALIAS, $contact->id]), ['body' => 'Hello'])->assertSessionHasNoErrors();
    $note = Activity::query()->where('type', 'activities.note')->sole();

    $this->actingAs($this->office['manager'])->put(route('activities.notes.update', $note), ['body' => 'Changed'])->assertForbidden();
    $this->actingAs($this->office['manager'])->delete(route('activities.notes.destroy', $note))->assertForbidden();
    $this->actingAs($this->office['agent'])->put(route('activities.notes.update', $note), ['body' => 'Mine'])->assertSessionHasNoErrors();
    expect($note->refresh()->body)->toBe('Mine');
    $this->actingAs($this->office['admin'])->delete(route('activities.notes.destroy', $note))->assertSessionHasNoErrors();
    expect(Activity::query()->whereKey($note->id)->exists())->toBeFalse();
});

test('a call counts as contacting the customer, a note does not', function () {
    $deal = Deal::factory()->ownedBy($this->office['agent'], $this->office['sales'])->create();
    $this->actingAs($this->office['agent']);

    $this->post(route('activities.timeline.notes.store', [Deal::ALIAS, $deal->id]), ['body' => 'Hello'])->assertSessionHasNoErrors();
    expect($deal->refresh()->first_contacted_at)->toBeNull();

    $this->post(route('activities.timeline.calls.store', [Deal::ALIAS, $deal->id]), ['direction' => 'outbound', 'outcome' => 'connected', 'occurred_at' => now()->addHour()->toIso8601String()])->assertSessionHasErrors('occurred_at');
    $this->post(route('activities.timeline.calls.store', [Deal::ALIAS, $deal->id]), ['direction' => 'outbound', 'outcome' => 'connected', 'duration_minutes' => 5])->assertSessionHasNoErrors();
    expect($deal->refresh()->first_contacted_at)->not->toBeNull();
});
