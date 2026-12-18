<?php

use App\Models\User;
use App\Modules\Notifications\Actions\NotifyUsers;
use App\Modules\Notifications\Contracts\NotificationChannelRegistry;
use App\Modules\Notifications\Data\NotificationData;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Models\Notification as StoredNotification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Notifications\StaffNotification;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Notifications\Fixtures\FakePushChannel;
use Tests\Feature\Modules\Notifications\Fixtures\NotificationTypes;
use Tests\Feature\Modules\Platform\Fixtures\Ledger\Models\LedgerEntry;

beforeEach(function () {
    registerFixtureModules();
    NotificationTypes::register();

    $this->previousMorphMap = Relation::morphMap();
    Relation::morphMap(['ledger.entry' => LedgerEntry::class]);
});

afterEach(function () {
    Relation::morphMap($this->previousMorphMap, false);
});

/**
 * A ledger entry the given users may view; everyone else is refused.
 *
 * @param  list<User>  $viewers
 */
function ledgerEntryVisibleTo(array $viewers): LedgerEntry
{
    $entry = (new LedgerEntry)->forceFill(['id' => 42]);
    $viewerIds = array_map(fn (User $user): int => $user->id, $viewers);

    Gate::define('view', fn (User $user, LedgerEntry $subject): bool => in_array($user->id, $viewerIds, true));

    return $entry;
}

it('stores an in-app notification with the title, link and subject', function () {
    $user = User::factory()->create();
    $entry = ledgerEntryVisibleTo([$user]);

    $sent = app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$user], new NotificationData(
        title: 'Entry posted',
        body: 'Invoice 1042 was posted.',
        url: '/testing/entries/42',
        subject: $entry,
    ));

    expect($sent)->toBe(1);

    $stored = StoredNotification::query()->sole();
    expect($stored->notifiable_type)->toBe('platform.user')
        ->and($stored->notifiable_id)->toBe($user->id)
        ->and($stored->read_at)->toBeNull()
        ->and($stored->data)->toBe([
            'type_key' => NotificationTypes::ENTRY_POSTED,
            'title' => 'Entry posted',
            'body' => 'Invoice 1042 was posted.',
            'url' => '/testing/entries/42',
            'subject_type' => 'ledger.entry',
            'subject_id' => 42,
        ]);
});

it('resolves each user\'s channels from the type defaults and their own preferences', function (string $type, ?array $storedChoice, bool $pushAvailable, array $expected) {
    Notification::fake();
    $user = User::factory()->create();

    if ($storedChoice !== null) {
        NotificationPreference::factory()->for($user)->choice($type, $storedChoice[0], $storedChoice[1])->create();
    }

    if ($pushAvailable) {
        app(NotificationChannelRegistry::class)->register(NotificationChannel::Push, FakePushChannel::class);
    }

    app(NotifyUsers::class)->handle($type, [$user], new NotificationData(title: 'Hello'));

    Notification::assertSentTo($user, StaffNotification::class, fn (StaffNotification $notification, array $channels): bool => $channels === $expected);
})->with([
    'type defaults: in-app and mail' => [NotificationTypes::ENTRY_POSTED, null, false, ['database', 'mail']],
    'mail switched off' => [NotificationTypes::ENTRY_POSTED, [NotificationChannel::Mail, false], false, ['database']],
    'push switched on before push can deliver' => [NotificationTypes::ENTRY_POSTED, [NotificationChannel::Push, true], false, ['database', 'mail']],
    'push switched on and push can deliver' => [NotificationTypes::ENTRY_POSTED, [NotificationChannel::Push, true], true, ['database', 'mail', FakePushChannel::class]],
    'push off by default even when it can deliver' => [NotificationTypes::ENTRY_POSTED, null, true, ['database', 'mail']],
    'a mandatory mail channel switched off' => [NotificationTypes::SECURITY_NOTICE, [NotificationChannel::Mail, false], false, ['database', 'mail']],
    'the in-app channel switched off' => [NotificationTypes::ENTRY_POSTED, [NotificationChannel::Database, false], false, ['database', 'mail']],
]);

it('applies another user\'s preferences only to that user', function () {
    Notification::fake();
    [$mailOff, $defaults] = User::factory()->count(2)->create();
    NotificationPreference::factory()->for($mailOff)->choice(NotificationTypes::ENTRY_POSTED, NotificationChannel::Mail, false)->create();

    app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$mailOff, $defaults], new NotificationData(title: 'Hello'));

    Notification::assertSentTo($mailOff, StaffNotification::class, fn (StaffNotification $notification, array $channels): bool => $channels === ['database']);
    Notification::assertSentTo($defaults, StaffNotification::class, fn (StaffNotification $notification, array $channels): bool => $channels === ['database', 'mail']);
});

it('sends nothing to a user who switched off the only channel of a type', function () {
    Notification::fake();
    $user = User::factory()->create();
    NotificationPreference::factory()->for($user)->choice(NotificationTypes::DAILY_SUMMARY, NotificationChannel::Mail, false)->create();

    $sent = app(NotifyUsers::class)->handle(NotificationTypes::DAILY_SUMMARY, [$user], new NotificationData(title: 'Your day'));

    expect($sent)->toBe(0);
    Notification::assertNothingSent();
});

it('queues every channel on the notifications queue after the transaction commits', function () {
    Queue::fake();
    $user = User::factory()->create();

    app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$user], new NotificationData(title: 'Hello'));

    Queue::assertPushedOn('notifications', SendQueuedNotifications::class);
    Queue::assertPushed(SendQueuedNotifications::class, 2);
    Queue::assertPushed(SendQueuedNotifications::class, fn (SendQueuedNotifications $job): bool => $job->queue === 'notifications'
        && $job->notification instanceof StaffNotification
        && $job->notification->afterCommit === true);
});

it('skips deactivated users', function () {
    Notification::fake();
    $active = User::factory()->create();
    $deactivated = User::factory()->create(['deactivated_at' => now()]);

    $sent = app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$active, $deactivated], new NotificationData(title: 'Hello'));

    expect($sent)->toBe(1);
    Notification::assertSentTo($active, StaffNotification::class);
    Notification::assertNotSentTo($deactivated, StaffNotification::class);
});

it('skips users who may not view the subject', function () {
    Notification::fake();
    Log::spy();
    [$viewer, $outsider] = User::factory()->count(2)->create();
    $entry = ledgerEntryVisibleTo([$viewer]);

    app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$viewer, $outsider], new NotificationData(title: 'Hello', subject: $entry));

    Notification::assertSentTo($viewer, StaffNotification::class);
    Notification::assertNotSentTo($outsider, StaffNotification::class);
    Log::shouldNotHaveReceived('warning');
});

it('sends a notification about a subject without a policy only to the Owner, and logs a warning', function () {
    Notification::fake();
    Log::spy();
    $owner = userWithRole(DefaultRole::Owner);
    $agent = User::factory()->create();
    $entry = (new LedgerEntry)->forceFill(['id' => 42]);

    $sent = app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$owner, $agent], new NotificationData(title: 'Hello', subject: $entry));

    expect($sent)->toBe(1);
    Notification::assertSentTo($owner, StaffNotification::class);
    Notification::assertNotSentTo($agent, StaffNotification::class);
    Log::shouldHaveReceived('warning')
        ->once()
        ->with('A staff notification names a subject that has no policy, so only the Owner receives it.', ['subject_type' => 'ledger.entry', 'subject_class' => LedgerEntry::class]);
});

it('sends nothing for a type of a disabled module', function () {
    Notification::fake();
    $user = User::factory()->create();

    $sent = app(NotifyUsers::class)->handle(NotificationTypes::REPORT_READY, [$user], new NotificationData(title: 'Report ready'));

    expect($sent)->toBe(0);
    Notification::assertNothingSent();
});

it('refuses a type that is not registered', function () {
    app(NotifyUsers::class)->handle('ledger.unknown', [User::factory()->create()], new NotificationData(title: 'Hello'));
})->throws(InvalidArgumentException::class, 'Notification type [ledger.unknown] is not registered.');

it('sends once per idempotency key', function () {
    Notification::fake();
    $user = User::factory()->create();
    $notify = fn (string $key): int => app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$user], new NotificationData(title: 'Hello'), $key);

    expect($notify('ledger:entry:42'))->toBe(1)
        ->and($notify('ledger:entry:42'))->toBe(0)
        ->and($notify('ledger:entry:43'))->toBe(1);
    Notification::assertSentToTimes($user, StaffNotification::class, 2);
});

it('keeps idempotency keys apart per type', function () {
    Notification::fake();
    $user = User::factory()->create();
    $notify = fn (string $type): int => app(NotifyUsers::class)->handle($type, [$user], new NotificationData(title: 'Hello'), 'deal:42');

    expect($notify(NotificationTypes::ENTRY_POSTED))->toBe(1)
        ->and($notify(NotificationTypes::SECURITY_NOTICE))->toBe(1)
        ->and($notify(NotificationTypes::ENTRY_POSTED))->toBe(0);
});

it('sends on a retry after the first attempt\'s transaction rolled back', function () {
    $user = User::factory()->create();
    $notify = fn (): int => app(NotifyUsers::class)->handle(NotificationTypes::ENTRY_POSTED, [$user], new NotificationData(title: 'Hello'), 'ledger:entry:42');

    try {
        DB::transaction(function () use ($notify): void {
            $notify();

            throw new RuntimeException('The calling action failed.');
        });
    } catch (RuntimeException) {
    }

    expect(StoredNotification::query()->count())->toBe(0)
        ->and($notify())->toBe(1)
        ->and(StoredNotification::query()->count())->toBe(1)
        ->and($notify())->toBe(0);
});
