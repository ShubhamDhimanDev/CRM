<?php

use App\Modules\Notifications\Models\Notification;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('prunes read notifications after 90 days and every notification after 180 days', function () {
    $kept = [
        Notification::factory()->read()->create(['created_at' => now()->subDays(89)]),
        Notification::factory()->create(['created_at' => now()->subDays(179)]),
    ];
    Notification::factory()->read()->create(['created_at' => now()->subDays(91)]);
    Notification::factory()->create(['created_at' => now()->subDays(181)]);

    $this->artisan('model:prune', ['--model' => [Notification::class]])->assertSuccessful();

    expect(Notification::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect($kept)->pluck('id')->sort()->values()->all());
});

it('schedules the pruning daily on one server', function () {
    $prune = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'model:prune') && str_contains((string) $event->command, 'Notification'));

    expect($prune)->not->toBeNull()
        ->and($prune->expression)->toBe('0 3 * * *')
        ->and($prune->onOneServer)->toBeTrue();
});
