<?php

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Actions\SetModuleEnabled;
use Tests\Feature\Modules\Integrations\Fixtures\FakeAdapter;
use Tests\Feature\Modules\Integrations\Fixtures\FakeCapability;
use Tests\Feature\Modules\Integrations\Fixtures\FakeProvider;

it('registers adapters by capability, so consumers find them through container tags', function () {
    $adapter = FakeProvider::register();
    $registry = app(ProviderRegistry::class);

    expect(iterator_to_array(app()->tagged(FakeCapability::class)))->toBe([$adapter])
        ->and($registry->adapters(FakeCapability::class))->toBe([$adapter])
        ->and(array_map(fn (ProviderDefinition $provider): string => $provider->key, $registry->providersWith(FakeCapability::class)))->toBe(['fake'])
        ->and($registry->providersWith(Countable::class))->toBe([])
        ->and($registry->checkerFor($registry->get('fake')))->toBe($adapter);
});

it('makes an adapter available only while its provider has an active connection', function () {
    $adapter = FakeProvider::register();

    expect($adapter->isAvailable())->toBeFalse();

    IntegrationConnection::factory()->failing()->withCredentials(['api_key' => 'sk_live_failing'])->create();

    expect($adapter->isAvailable())->toBeFalse();

    IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_available'])->create();

    expect($adapter->isAvailable())->toBeTrue()
        ->and($adapter->ping())->toBe('pong:17');
});

it('makes an adapter unavailable while its stored keys cannot be read', function () {
    $adapter = FakeProvider::register();
    IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_unreadable'])->withUnreadableCredentials()->create();

    expect($adapter->isAvailable())->toBeFalse();
});

it('makes an adapter unavailable while the consumer module it serves is switched off', function () {
    registerFixtureModules();
    $adapter = FakeProvider::register(module: 'ledger');
    IntegrationConnection::factory()->withCredentials(['api_key' => 'sk_live_ledger'])->create();

    expect($adapter->isAvailable())->toBeTrue();

    app(SetModuleEnabled::class)->handle(null, 'invoicing', false);
    app(SetModuleEnabled::class)->handle(null, 'ledger', false);

    expect($adapter->isAvailable())->toBeFalse();
});

it('refuses invalid provider definitions', function (ProviderDefinition $definition, string $message) {
    FakeProvider::register();

    expect(fn () => app(ProviderRegistry::class)->register($definition))
        ->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a taken key' => fn () => [FakeProvider::definition(), 'Provider [fake] is already registered.'],
    'a key that is not snake_case' => fn () => [new ProviderDefinition('Fake-Two', 'Two', 'Two.'), 'Provider key [Fake-Two] must be snake_case and at most 50 characters.'],
    'an adapter that does not implement its contract' => fn () => [
        new ProviderDefinition('other', 'Other', 'Other.', capabilities: [FakeCapability::class => stdClass::class]),
        'Adapter [stdClass] of provider [other] must implement ['.FakeCapability::class.'].',
    ],
    'a capability that is not an interface' => fn () => [
        new ProviderDefinition('other', 'Other', 'Other.', capabilities: [FakeAdapter::class => FakeAdapter::class]),
        'Capability ['.FakeAdapter::class.'] of provider [other] must be an interface',
    ],
    'a checker that is not a checker' => fn () => [
        new ProviderDefinition('other', 'Other', 'Other.', checker: stdClass::class),
        'Checker [stdClass] of provider [other] must implement',
    ],
    'a repeated field' => fn () => [
        new ProviderDefinition('other', 'Other', 'Other.', fields: [new ProviderField('api_key', 'Key'), new ProviderField('api_key', 'Key again')]),
        'Provider [other] declares the same field twice.',
    ],
    'a plain field named like a secret' => fn () => [
        new ProviderDefinition('other', 'Other', 'Other.', fields: [new ProviderField('account_id', 'Account'), new ProviderField('webhook_token', 'Webhook token')]),
        'Field [webhook_token] of provider [other] is named like a secret, so it must be declared with secret: true.',
    ],
]);
