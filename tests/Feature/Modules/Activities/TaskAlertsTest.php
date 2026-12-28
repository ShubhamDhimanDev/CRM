<?php

use App\Models\User;
use App\Modules\Activities\Actions\CreateTask;
use App\Modules\Activities\Data\TaskData;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Activities\Events\TaskAssigned;
use App\Modules\Activities\Listeners\NotifyTaskAssignee;
use App\Modules\Activities\Models\Task;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    storeSettings(RegionalSettings::class, ['timezone' => 'Australia/Sydney', 'locale' => 'en_AU', 'date_format' => 'DD/MM/YYYY', 'time_format' => '24h']);
    $this->office = salesOffice();
    $this->form = fn (User $owner, array $values = []): array => [
        'title' => 'Call back', 'type' => 'call', 'description' => null, 'due_date' => null, 'due_time' => null, 'owner_id' => $owner->id, 'context_type' => null, 'context_id' => null, ...$values,
    ];
    $this->actingAs($this->office['manager']);
});

it('tells a user about a task somebody else gave them, with the time it is due there', function (?string $date, ?string $time, string $body) {
    $this->post(route('activities.tasks.store'), ($this->form)($this->office['agent'], ['due_date' => $date, 'due_time' => $time]))->assertSessionHasNoErrors();

    expect(alertedUsers(NotifyTaskAssignee::TYPE))->toBe([$this->office['agent']->id])
        ->and(staffAlerts(NotifyTaskAssignee::TYPE)->sole()->data)
        ->title->toBe('New task: Call back')
        ->body->toBe($this->office['manager']->name.' gave it to you.'.$body)
        ->url->toBe('/tasks');
})->with([
    'no date' => [null, null, ''],
    'a day' => ['2027-01-05', null, ' Due 05/01/2027.'],
    'a time' => ['2027-01-05', '08:30', ' Due 05/01/2027 08:30.'],
]);

it('tells the new owner when a task changes hands, and nobody when only its text changes', function () {
    $this->post(route('activities.tasks.store'), ($this->form)($this->office['manager']))->assertSessionHasNoErrors();
    $task = Task::query()->sole();

    $this->put(route('activities.tasks.update', $task), ($this->form)($this->office['colleague']))->assertSessionHasNoErrors();
    $this->put(route('activities.tasks.update', $task), ($this->form)($this->office['colleague'], ['title' => 'Call back today']))->assertSessionHasNoErrors();

    expect(alertedUsers(NotifyTaskAssignee::TYPE))->toBe([$this->office['colleague']->id]);
});

it('tells nobody about a task they gave themselves or that a rule made', function () {
    $this->post(route('activities.tasks.store'), ($this->form)($this->office['manager']))->assertSessionHasNoErrors();
    app(CreateTask::class)->handle(null, new TaskData(title: 'Call back', type: 'call', ownerId: $this->office['agent']->id));

    expect(Task::query()->count())->toBe(2)
        ->and(staffAlerts(NotifyTaskAssignee::TYPE))->toBeEmpty();
});

it('tells nobody when the task is done or with another user meanwhile', function (array $values) {
    $task = Task::factory()->create(['owner_id' => $this->office['agent']->id]);
    $task->forceFill($values)->save();

    app(NotifyTaskAssignee::class)->handle(new TaskAssigned($task->id, $this->office['agent']->id, $this->office['manager']->id));

    expect(staffAlerts(NotifyTaskAssignee::TYPE))->toBeEmpty();
})->with([
    'completed' => [['status' => TaskStatus::Completed]],
    'cancelled' => [['status' => TaskStatus::Cancelled]],
    'with another user' => [fn () => ['owner_id' => $this->office['colleague']->id]],
]);
