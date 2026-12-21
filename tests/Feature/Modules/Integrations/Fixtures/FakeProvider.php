<?php

namespace Tests\Feature\Modules\Integrations\Fixtures;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Enums\AuthType;

/**
 * An API-key provider for tests: a required secret `api_key`, an optional
 * secret `signing_secret` and an optional plain `account_id` setting,
 * serving `FakeCapability` through `FakeAdapter`, which is also its checker.
 */
final class FakeProvider
{
    public const string KEY = 'fake';

    /**
     * Registers the provider and binds one `FakeAdapter` instance.
     */
    public static function register(?string $module = null, bool $withChecker = true): FakeAdapter
    {
        $adapter = app(FakeAdapter::class);
        app()->instance(FakeAdapter::class, $adapter);

        app(ProviderRegistry::class)->register(self::definition($module, $withChecker));

        return $adapter;
    }

    public static function definition(?string $module = null, bool $withChecker = true): ProviderDefinition
    {
        return new ProviderDefinition(
            key: self::KEY,
            label: 'Fake provider',
            description: 'A provider used by the tests.',
            authType: AuthType::ApiKey,
            fields: [
                new ProviderField('api_key', 'API key', secret: true, help: 'From the fake dashboard.'),
                new ProviderField('signing_secret', 'Signing secret', secret: true, required: false),
                new ProviderField('account_id', 'Account ID', required: false),
            ],
            capabilities: [FakeCapability::class => FakeAdapter::class],
            module: $module,
            checker: $withChecker ? FakeAdapter::class : null,
        );
    }
}
