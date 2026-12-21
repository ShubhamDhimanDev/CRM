<?php

use App\Modules\Integrations\Actions\CheckConnection;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Jobs\QueueConnectionHealthChecks;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Integrations\Fixtures\FakeProvider;

beforeEach(function () {
    $this->adapter = FakeProvider::register();
    CarbonImmutable::setTestNow('2026-12-18 10:00:00');
});

it('marks a passing connection active with its last success time', function () {
    Event::fake([ConnectionStatusChanged::class]);
    $connection = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'sk_live_check'])->create();

    expect(app(CheckConnection::class)->handle($connection))->toBe(ConnectionStatus::Active);

    $connection->refresh();

    expect($connection->status)->toBe(ConnectionStatus::Active)
        ->and($connection->last_success_at?->toDateTimeString())->toBe('2026-12-18 10:00:00')
        ->and($connection->lastCheckedAt()?->toDateTimeString())->toBe('2026-12-18 10:00:00')
        ->and($this->adapter->checked)->toBe([$connection->id]);

    Event::assertDispatched(ConnectionStatusChanged::class, fn (ConnectionStatusChanged $event): bool => $event->connectionId === $connection->id
        && $event->from === ConnectionStatus::Pending
        && $event->to === ConnectionStatus::Active);
});

it('marks a failing connection as error, or revoked when the provider refused it for good', function (bool $revoked, ConnectionStatus $status) {
    Event::fake([ConnectionStatusChanged::class]);
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_check'])->create();
    $this->adapter->willReturn(ConnectionCheckResult::failed('HTTP 401 (invalid_api_key)', revoked: $revoked));

    app(CheckConnection::class)->handle($connection);

    $connection->refresh();

    expect($connection->status)->toBe($status)
        ->and($connection->last_error)->toBe('HTTP 401 (invalid_api_key)')
        ->and($connection->last_error_at?->toDateTimeString())->toBe('2026-12-18 10:00:00');

    Event::assertDispatched(ConnectionStatusChanged::class, fn (ConnectionStatusChanged $event): bool => $event->to === $status);
})->with([
    'temporary failure' => [false, ConnectionStatus::Error],
    'credentials refused' => [true, ConnectionStatus::Revoked],
]);

it('dispatches no event when the status stays the same', function () {
    Event::fake([ConnectionStatusChanged::class]);
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_check'])->create();

    app(CheckConnection::class)->handle($connection);

    Event::assertNotDispatched(ConnectionStatusChanged::class);
});

it('cuts a long failure message to the column width', function () {
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_check'])->create();
    $this->adapter->willReturn(ConnectionCheckResult::failed(str_repeat('x', 800)));

    app(CheckConnection::class)->handle($connection);

    expect(mb_strlen((string) $connection->refresh()->last_error))->toBe(500);
});

it('drops the result of a check whose secrets were replaced meanwhile', function () {
    $checked = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'sk_live_old'])->create();

    $current = IntegrationConnection::query()->findOrFail($checked->id);
    $current->setCredentials(new Credentials(['api_key' => 'sk_live_new']));
    $current->save();

    app(CheckConnection::class)->handle($checked);

    expect($current->refresh()->status)->toBe(ConnectionStatus::Pending)
        ->and($current->last_success_at)->toBeNull();
});

it('drops the result of a check whose settings were changed meanwhile', function () {
    $checked = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'sk_live_check'])->create(['settings' => ['account_id' => 'acct_old']]);

    IntegrationConnection::query()->findOrFail($checked->id)->update(['settings' => ['account_id' => 'acct_new']]);
    app(CheckConnection::class)->handle($checked);

    expect($checked->refresh()->status)->toBe(ConnectionStatus::Pending)
        ->and($checked->last_success_at)->toBeNull();
});

it('keeps the result of the check that started last, whichever finishes last', function (bool $olderFinishesLast) {
    $connection = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'sk_live_check'])->create();
    $older = CarbonImmutable::now();
    $newer = $older->addSeconds(20);

    // While one check is running, the other one starts and finishes.
    $this->adapter->whileChecking(function () use ($connection, $olderFinishesLast, $older, $newer): void {
        CarbonImmutable::setTestNow($olderFinishesLast ? $newer : $older);
        $this->adapter->willReturn($olderFinishesLast ? ConnectionCheckResult::passed() : ConnectionCheckResult::failed('Old result'));
        app(CheckConnection::class)->handle($connection->fresh());

        CarbonImmutable::setTestNow($newer->addSeconds(20));
        $this->adapter->willReturn($olderFinishesLast ? ConnectionCheckResult::failed('Old result') : ConnectionCheckResult::passed());
    });

    CarbonImmutable::setTestNow($olderFinishesLast ? $older : $newer);
    $status = app(CheckConnection::class)->handle($connection);

    expect($status)->toBe(ConnectionStatus::Active)
        ->and($connection->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and($connection->last_error)->toBeNull()
        ->and($this->adapter->checked)->toHaveCount(2);
})->with(['older finishes last' => true, 'newer finishes last' => false]);

it('marks a connection whose stored keys cannot be read as error, without calling the provider', function () {
    $connection = IntegrationConnection::factory()->withUnreadableCredentials()->create();

    CheckConnectionHealth::dispatch($connection->id);

    $connection->refresh();

    expect($connection->status)->toBe(ConnectionStatus::Error)
        ->and($connection->last_error)->toBe('The stored keys can no longer be read. Enter them again, or disconnect.')
        ->and($this->adapter->checked)->toBe([]);
});

it('leaves disconnected and revoked connections alone', function (ConnectionStatus $status) {
    $connection = IntegrationConnection::factory()->create(['status' => $status]);

    expect(app(CheckConnection::class)->handle($connection))->toBe($status)
        ->and($this->adapter->checked)->toBe([]);
})->with([ConnectionStatus::Disconnected, ConnectionStatus::Revoked]);

it('checks a connection from a job on the integrations queue', function () {
    $connection = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'sk_live_check'])->create();

    CheckConnectionHealth::dispatch($connection->id);

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Active)
        ->and((new CheckConnectionHealth($connection->id))->queue)->toBe('integrations');
});

it('queues an hourly check for every active, failing and still pending connection of a provider with a checker', function () {
    Queue::fake();
    $active = IntegrationConnection::factory()->withCredentials(['api_key' => 'a1b2'])->create();
    $failing = IntegrationConnection::factory()->failing()->withCredentials(['api_key' => 'c3d4'])->create();
    $stuck = IntegrationConnection::factory()->pending()->withCredentials(['api_key' => 'e5f6'])->create();
    IntegrationConnection::factory()->disconnected()->create();
    IntegrationConnection::factory()->create(['status' => ConnectionStatus::Revoked]);
    IntegrationConnection::factory()->forProvider('uninstalled')->create();

    app()->call([new QueueConnectionHealthChecks, 'handle']);

    expect(Queue::pushed(CheckConnectionHealth::class)->pluck('connectionId')->all())->toBe([$active->id, $failing->id, $stuck->id]);

    $event = collect(app(Schedule::class)->events())->first(fn ($event): bool => $event->description === 'integrations:health-checks');

    expect($event?->expression)->toBe('0 * * * *');
});
