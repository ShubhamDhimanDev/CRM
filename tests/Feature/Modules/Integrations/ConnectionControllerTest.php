<?php

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Integrations\Fixtures\FakeAdapter;
use Tests\Feature\Modules\Integrations\Fixtures\FakeProvider;

beforeEach(function () {
    FakeProvider::register();
    Queue::fake();
});

it('lists connections with status and last check time, and the providers to connect', function () {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_list_page_secret'])
        ->failing('HTTP 401 (invalid_api_key)')
        ->create(['label' => 'Main account', 'settings' => ['account_id' => 'acct_42']]);
    IntegrationConnection::factory()->disconnected()->create(['label' => 'Old account']);

    $response = $this->actingAs(adminUser())
        ->get(route('integrations.connections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('integrations/admin/connections')
            ->where('can.manage', true)
            ->where('providers', fn (Collection $providers): bool => $providers->firstWhere('key', 'fake')['isConnected'] === true)
            ->has('connections.data', 2)
            ->where('connections.data.1.status', 'disconnected'));

    expect($response->inertiaProps('connections.data.0'))->toBe([
        'id' => $connection->id,
        'provider' => 'fake',
        'providerLabel' => 'Fake provider',
        'isInstalled' => true,
        'label' => 'Main account',
        'status' => 'error',
        'statusLabel' => 'Error',
        'owner' => null,
        'externalAccountId' => null,
        'settings' => [['key' => 'account_id', 'label' => 'Account ID', 'value' => 'acct_42']],
        'credentials' => [
            ['key' => 'api_key', 'label' => 'API key', 'isSet' => true],
            ['key' => 'signing_secret', 'label' => 'Signing secret', 'isSet' => false],
        ],
        'needsCredentials' => false,
        'canCheck' => true,
        'lastCheckedAt' => $connection->last_error_at->toIso8601String(),
        'lastError' => 'HTTP 401 (invalid_api_key)',
        'connectedAt' => $connection->created_at->toIso8601String(),
    ]);
});

it('sends users without the view permission away', function () {
    $this->get(route('integrations.connections.index'))->assertRedirect(route('login'));

    $this->actingAs(userWithRole(DefaultRole::Agent))
        ->get(route('integrations.connections.index'))
        ->assertForbidden();
});

it('lets viewers see the page but not change connections', function () {
    $viewer = userWithPermissions(['integrations.connection.view']);
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_viewer_secret'])->create();

    $this->actingAs($viewer)->get(route('integrations.connections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.manage', false));

    $this->actingAs($viewer)->post(route('integrations.connections.store'), ['provider' => 'fake', 'label' => 'X', 'credentials' => ['api_key' => 'k']])->assertForbidden();
    $this->actingAs($viewer)->put(route('integrations.connections.update', $connection), ['label' => 'Renamed'])->assertForbidden();
    $this->actingAs($viewer)->post(route('integrations.connections.check', $connection))->assertForbidden();
    $this->actingAs($viewer)->delete(route('integrations.connections.destroy', $connection))->assertForbidden();

    expect($connection->refresh()->label)->not->toBe('Renamed')
        ->and($connection->status)->toBe(ConnectionStatus::Active)
        ->and(AuditLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('connects a provider: secrets encrypted, settings plain, audited, checked on the integrations queue', function () {
    $admin = adminUser();

    $this->actingAs($admin)
        ->post(route('integrations.connections.store'), [
            'provider' => 'fake',
            'label' => 'Main account',
            'settings' => ['account_id' => 'acct_42'],
            'credentials' => ['api_key' => 'sk_live_connect_secret', 'signing_secret' => ''],
        ])
        ->assertRedirect(route('integrations.connections.index'))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Main account connected.']);

    $connection = IntegrationConnection::query()->sole();

    expect($connection->provider)->toBe('fake')
        ->and($connection->status)->toBe(ConnectionStatus::Pending)
        ->and($connection->settings)->toBe(['account_id' => 'acct_42'])
        ->and($connection->secrets()->reveal())->toBe(['api_key' => 'sk_live_connect_secret'])
        ->and($connection->connected_by)->toBe($admin->id);

    $audit = AuditLog::query()->where('event', 'integrations.connection.connected')->sole();

    expect($audit->subject_type)->toBe('integrations.connection')
        ->and($audit->subject_id)->toBe($connection->id)
        ->and($audit->actor_id)->toBe($admin->id)
        ->and($audit->diff['after'])->toBe(['provider' => 'fake', 'label' => 'Main account', 'status' => 'pending', 'settings' => ['account_id' => 'acct_42']])
        ->and($audit->context)->toBe(['credential_fields_set' => ['api_key']]);

    Queue::assertPushedOn('integrations', CheckConnectionHealth::class, fn (CheckConnectionHealth $job): bool => $job->connectionId === $connection->id);
});

it('connects a provider without a checker as active, with nothing queued', function () {
    app()->forgetInstance(ProviderRegistry::class);
    FakeProvider::register(withChecker: false);

    $this->actingAs(adminUser())->post(route('integrations.connections.store'), [
        'provider' => 'fake',
        'label' => 'Main account',
        'credentials' => ['api_key' => 'sk_live_no_checker'],
    ])->assertSessionHasNoErrors();

    expect(IntegrationConnection::query()->sole()->status)->toBe(ConnectionStatus::Active);
    Queue::assertNothingPushed();
});

it('validates the connect form with the provider\'s own fields', function () {
    $this->actingAs(adminUser())
        ->post(route('integrations.connections.store'), ['provider' => 'fake'])
        ->assertSessionHasErrors([
            'label' => 'The label field is required.',
            'credentials.api_key' => 'The api key field is required.',
        ]);

    $this->actingAs(adminUser())
        ->post(route('integrations.connections.store'), ['provider' => 'unknown', 'label' => 'X'])
        ->assertSessionHasErrors(['provider' => 'The selected provider is invalid.']);

    expect(IntegrationConnection::query()->count())->toBe(0);
});

it('refuses a second open connection of the same provider', function () {
    IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_first'])->create();

    $this->actingAs(adminUser())
        ->post(route('integrations.connections.store'), [
            'provider' => 'fake',
            'label' => 'Second',
            'credentials' => ['api_key' => 'sk_live_second'],
        ])
        ->assertSessionHasErrors(['provider' => 'Fake provider is already connected. Change or disconnect that connection first.']);

    expect(IntegrationConnection::query()->count())->toBe(1)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('connects again after a disconnect', function () {
    IntegrationConnection::factory()->disconnected()->create();

    $this->actingAs(adminUser())->post(route('integrations.connections.store'), [
        'provider' => 'fake',
        'label' => 'New account',
        'credentials' => ['api_key' => 'sk_live_again'],
    ])->assertSessionHasNoErrors();

    expect(IntegrationConnection::query()->count())->toBe(2);
});

it('says to try again when another connect of the same provider is still running', function () {
    Sleep::fake(syncWithCarbon: true);
    CarbonImmutable::setTestNow('2026-12-21 10:00:00');
    Cache::lock('integrations:connect:fake', 60)->get();

    $this->actingAs(adminUser())
        ->post(route('integrations.connections.store'), [
            'provider' => 'fake',
            'label' => 'Second',
            'credentials' => ['api_key' => 'sk_live_waiting'],
        ])
        ->assertSessionHasErrors(['provider' => 'Fake provider is being connected by someone else right now. Try again in a moment.']);

    expect(IntegrationConnection::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('updates the label and keeps a secret left blank', function () {
    $admin = adminUser();
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_keep_me'])
        ->create(['label' => 'Main account', 'settings' => ['account_id' => 'acct_1']]);

    $this->actingAs($admin)
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Renamed',
            'settings' => ['account_id' => 'acct_1'],
            'credentials' => ['api_key' => ''],
        ])
        ->assertRedirect(route('integrations.connections.index'))
        ->assertSessionHasNoErrors();

    $connection->refresh();

    expect($connection->label)->toBe('Renamed')
        ->and($connection->secrets()->reveal())->toBe(['api_key' => 'sk_live_keep_me'])
        ->and($connection->status)->toBe(ConnectionStatus::Active)
        ->and(AuditLog::query()->pluck('event')->all())->toBe(['integrations.connection.updated']);

    expect(AuditLog::query()->sole()->diff)->toBe([
        'before' => ['label' => 'Main account'],
        'after' => ['label' => 'Renamed'],
    ]);
    Queue::assertNothingPushed();
});

it('checks the connection again after a settings change, without the old error', function () {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_keep_me'])
        ->failing('Unknown account acct_1')
        ->create(['label' => 'Main account', 'settings' => ['account_id' => 'acct_1']]);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'settings' => ['account_id' => 'acct_2'],
        ])
        ->assertSessionHasNoErrors();

    $connection->refresh();

    expect($connection->status)->toBe(ConnectionStatus::Pending)
        ->and($connection->last_error)->toBeNull()
        ->and($connection->secrets()->reveal())->toBe(['api_key' => 'sk_live_keep_me'])
        ->and(AuditLog::query()->sole()->diff)->toBe([
            'before' => ['settings' => ['account_id' => 'acct_1'], 'status' => 'error'],
            'after' => ['settings' => ['account_id' => 'acct_2'], 'status' => 'pending'],
        ]);
    Queue::assertPushed(CheckConnectionHealth::class, fn (CheckConnectionHealth $job): bool => $job->connectionId === $connection->id);
});

it('checks a revoked connection again when its key is entered again, even the same one', function (string $key) {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_revoked'])
        ->failing('The key was revoked')
        ->create(['label' => 'Main account', 'status' => ConnectionStatus::Revoked]);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'credentials' => ['api_key' => $key],
        ])
        ->assertSessionHasNoErrors();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Pending)
        ->and($connection->last_error)->toBeNull()
        ->and($connection->secrets()->get('api_key'))->toBe($key);
    Queue::assertPushed(CheckConnectionHealth::class, 1);
})->with(['the same key' => 'sk_live_revoked', 'another key' => 'sk_live_replacement']);

it('leaves a revoked connection revoked when only its label changes', function () {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_revoked'])
        ->create(['label' => 'Main account', 'status' => ConnectionStatus::Revoked]);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), ['label' => 'Renamed'])
        ->assertSessionHasNoErrors();

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Revoked)
        ->and($connection->label)->toBe('Renamed');
    Queue::assertNothingPushed();
});

it('does not show an old error beside a connection being checked', function () {
    IntegrationConnection::factory()->failing()->withCredentials(['api_key' => 'sk_live_check'])->create(['status' => ConnectionStatus::Pending]);

    $this->actingAs(adminUser())
        ->get(route('integrations.connections.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('connections.data.0.status', 'pending')
            ->where('connections.data.0.lastError', null));
});

it('replaces a secret, audits the changed field names and checks the connection again', function () {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_old_value'])
        ->create(['label' => 'Main account']);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'credentials' => ['api_key' => 'sk_live_new_value'],
        ])
        ->assertSessionHasNoErrors();

    $connection->refresh();

    expect($connection->secrets()->get('api_key'))->toBe('sk_live_new_value')
        ->and($connection->status)->toBe(ConnectionStatus::Pending)
        ->and(AuditLog::query()->where('event', 'integrations.connection.credentials_changed')->sole()->context)
        ->toBe(['credential_fields_changed' => ['api_key']])
        ->and(AuditLog::query()->where('event', 'integrations.connection.updated')->sole()->diff)
        ->toBe(['before' => ['status' => 'active'], 'after' => ['status' => 'pending']]);

    Queue::assertPushed(CheckConnectionHealth::class, 1);
});

it('records nothing when an update changes nothing', function () {
    $connection = IntegrationConnection::factory()
        ->withCredentials(['api_key' => 'sk_live_same'])
        ->create(['label' => 'Main account']);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'credentials' => ['api_key' => 'sk_live_same'],
        ])
        ->assertSessionHasNoErrors();

    expect(AuditLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('does not take settings stored in another key order for a change', function () {
    app(ProviderRegistry::class)->register(new ProviderDefinition('regional', 'Regional', 'Two plain fields.', fields: [
        new ProviderField('region', 'Region'),
        new ProviderField('account_id', 'Account ID'),
    ], checker: FakeAdapter::class));
    $connection = IntegrationConnection::factory()->forProvider('regional')
        ->create(['label' => 'Main account', 'settings' => ['account_id' => 'acct_1', 'region' => 'eu']]);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'settings' => ['region' => 'eu', 'account_id' => 'acct_1'],
        ])
        ->assertSessionHasNoErrors();

    expect(AuditLog::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses to change a disconnected connection', function () {
    $connection = IntegrationConnection::factory()->disconnected()->create(['label' => 'Old account']);

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Renamed',
            'credentials' => ['api_key' => 'sk_live_revive'],
        ])
        ->assertSessionHasErrors(['connection' => 'This connection is disconnected. Connect Fake provider again instead.']);

    expect($connection->refresh()->label)->toBe('Old account')
        ->and($connection->credentials)->toBeNull();
});

it('refuses to change the secrets of a user\'s own connection', function () {
    $connection = IntegrationConnection::factory()->forUser()->withCredentials(['api_key' => 'sk_live_mailbox'])->create();

    $this->actingAs(adminUser())
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Renamed',
            'credentials' => ['api_key' => 'sk_live_taken_over'],
        ])
        ->assertSessionHasErrors(['connection' => 'Fake provider is connected through its own sign-in flow.']);

    expect($connection->refresh()->secrets()->get('api_key'))->toBe('sk_live_mailbox');
});

it('disconnects: secrets deleted, status disconnected, audited once', function () {
    $admin = adminUser();
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_bye'])->create(['label' => 'Main account']);

    $this->actingAs($admin)
        ->delete(route('integrations.connections.destroy', $connection))
        ->assertRedirect(route('integrations.connections.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Main account disconnected.']);

    $this->actingAs($admin)->delete(route('integrations.connections.destroy', $connection));

    $connection->refresh();

    expect($connection->status)->toBe(ConnectionStatus::Disconnected)
        ->and($connection->credentials)->toBeNull()
        ->and($connection->getRawOriginal('credentials'))->toBeNull();

    $audit = AuditLog::query()->sole();

    expect($audit->event)->toBe('integrations.connection.disconnected')
        ->and($audit->actor_id)->toBe($admin->id)
        ->and($audit->diff)->toBe(['before' => ['status' => 'active'], 'after' => ['status' => 'disconnected']]);
});

it('shows a connection whose stored keys cannot be read as needing them again', function () {
    IntegrationConnection::factory()->withUnreadableCredentials()->create(['label' => 'Main account']);
    IntegrationConnection::factory()->forUser()->withCredentials(['api_key' => 'sk_live_readable'])->create();

    $this->actingAs(adminUser())
        ->get(route('integrations.connections.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('connections.data', 2)
            ->where('connections.data.0.status', 'error')
            ->where('connections.data.0.statusLabel', 'Error')
            ->where('connections.data.0.needsCredentials', true)
            ->where('connections.data.0.credentials.0.isSet', false)
            ->where('connections.data.0.canCheck', false)
            ->where('connections.data.0.lastError', 'The stored keys can no longer be read. Enter them again, or disconnect.')
            ->where('connections.data.1.status', 'active')
            ->where('connections.data.1.needsCredentials', false));
});

it('replaces stored keys that cannot be read, once the required ones are entered again', function () {
    $connection = IntegrationConnection::factory()->withUnreadableCredentials()->create(['label' => 'Main account']);
    $admin = adminUser();

    $this->actingAs($admin)
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'credentials' => ['signing_secret' => 'whsec_only_this'],
        ])
        ->assertSessionHasErrors(['credentials.api_key' => 'The stored keys can no longer be read. Enter the api key again.']);

    expect($connection->refresh()->hasUnreadableCredentials())->toBeTrue();

    $this->actingAs($admin)
        ->put(route('integrations.connections.update', $connection), [
            'label' => 'Main account',
            'credentials' => ['api_key' => 'sk_live_entered_again'],
        ])
        ->assertSessionHasNoErrors();

    expect($connection->refresh()->secrets()->reveal())->toBe(['api_key' => 'sk_live_entered_again'])
        ->and($connection->status)->toBe(ConnectionStatus::Pending)
        ->and(AuditLog::query()->where('event', 'integrations.connection.credentials_changed')->sole()->context)
        ->toBe(['credential_fields_changed' => ['api_key']]);
    Queue::assertPushed(CheckConnectionHealth::class, 1);
});

it('disconnects a connection whose stored keys cannot be read', function () {
    $connection = IntegrationConnection::factory()->withUnreadableCredentials()->create();

    $this->actingAs(adminUser())
        ->delete(route('integrations.connections.destroy', $connection))
        ->assertRedirect(route('integrations.connections.index'));

    expect($connection->refresh()->status)->toBe(ConnectionStatus::Disconnected)
        ->and($connection->getRawOriginal('credentials'))->toBeNull();
});

it('queues a check from the check button only for a checkable connection', function () {
    $active = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_check'])->create();
    $disconnected = IntegrationConnection::factory()->disconnected()->create();

    $this->actingAs(adminUser())->post(route('integrations.connections.check', $active))->assertRedirect(route('integrations.connections.index'));
    $this->actingAs(adminUser())->post(route('integrations.connections.check', $disconnected))->assertRedirect(route('integrations.connections.index'));

    Queue::assertPushed(CheckConnectionHealth::class, 1);
    Queue::assertPushed(CheckConnectionHealth::class, fn (CheckConnectionHealth $job): bool => $job->connectionId === $active->id);
});
