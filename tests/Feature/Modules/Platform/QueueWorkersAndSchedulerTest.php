<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\DevCommands;

/**
 * The commands `php artisan dev` runs, keyed by process name.
 *
 * @return array<string, string>
 */
function devProcesses(): array
{
    return array_column(DevCommands::commands(), 'command', 'name');
}

test('the dev command runs one worker for every named queue in priority order', function () {
    expect(devProcesses())->toHaveKey(
        'queue',
        'php artisan queue:listen --queue=webhooks,notifications,default,automation,integrations,imports,reports --tries=1 --timeout=0',
    );
});

test('the dev command runs the scheduler', function () {
    expect(devProcesses())->toHaveKey('scheduler', 'php artisan schedule:work');
});

test('failed jobs older than 30 days are pruned daily', function () {
    $prune = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-failed --hours=720'));

    expect($prune)->not->toBeNull()
        ->and($prune->expression)->toBe('0 0 * * *')
        ->and($prune->onOneServer)->toBeTrue();
});
