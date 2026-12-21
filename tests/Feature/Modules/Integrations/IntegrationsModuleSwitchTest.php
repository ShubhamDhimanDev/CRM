<?php

use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Jobs\QueueConnectionHealthChecks;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Contracts\NavigationRegistry;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Integrations\Fixtures\FakeProvider;

/*
| TASK-0031 criterion 4: Integrations can be switched off like any optional
| module: no reachable routes, no navigation, no jobs, no adapters.
*/

beforeEach(function () {
    $this->adapter = FakeProvider::register();
});

it('is an optional module, on by default, that the modules page can switch off', function () {
    $modules = app(ModuleRegistry::class);

    expect($modules->isCore('integrations'))->toBeFalse()
        ->and($modules->isEnabled('integrations'))->toBeTrue()
        ->and($modules->refusalFor('integrations', false))->toBeNull();

    $this->actingAs(adminUser())
        ->put(route('platform.modules.update', 'integrations'), ['enabled' => false])
        ->assertSessionHasNoErrors();

    expect($modules->isEnabled('integrations'))->toBeFalse();
});

it('lists the connections page in the admin menu only while switched on', function () {
    $admin = adminUser();
    $navigation = app(NavigationRegistry::class);
    $links = fn (): array => collect($navigation->adminForUser($admin))->pluck('items')->flatten(1)->pluck('key')->all();

    expect($links())->toContain('integrations.connections');

    app(SetModuleEnabled::class)->handle(null, 'integrations', false);

    expect($links())->not->toContain('integrations.connections');
});

it('answers 404 on every route while switched off, even to the Owner', function () {
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_switched_off'])->create();
    app(SetModuleEnabled::class)->handle(null, 'integrations', false);
    $owner = userWithRole(DefaultRole::Owner);

    $this->actingAs($owner)->get(route('integrations.connections.index'))->assertNotFound();
    $this->actingAs($owner)->post(route('integrations.connections.store'), ['provider' => 'fake', 'label' => 'X', 'credentials' => ['api_key' => 'k']])->assertNotFound();
    $this->actingAs($owner)->put(route('integrations.connections.update', $connection), ['label' => 'Renamed'])->assertNotFound();
    $this->actingAs($owner)->post(route('integrations.connections.check', $connection))->assertNotFound();
    $this->actingAs($owner)->delete(route('integrations.connections.destroy', $connection))->assertNotFound();

    expect($owner->can('viewAny', IntegrationConnection::class))->toBeFalse()
        ->and($owner->can('integrations.connection.manage'))->toBeFalse()
        ->and($connection->refresh()->label)->not->toBe('Renamed');
});

it('runs no health checks and offers no adapters while switched off', function () {
    Queue::fake();
    $connection = IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_switched_off'])->create();

    expect($this->adapter->isAvailable())->toBeTrue();

    app(SetModuleEnabled::class)->handle(null, 'integrations', false);

    app()->call([new QueueConnectionHealthChecks, 'handle']);
    app()->call([new CheckConnectionHealth($connection->id), 'handle']);

    Queue::assertNotPushed(CheckConnectionHealth::class);

    expect($this->adapter->checked)->toBe([])
        ->and($this->adapter->isAvailable())->toBeFalse();
});
