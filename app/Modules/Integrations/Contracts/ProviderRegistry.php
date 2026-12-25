<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Platform\Actions\RecordAudit;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Every provider the install can connect to, and the adapters each one
 * registers by capability (DES-0004 I1, "Contracts and adapters").
 *
 * Bound as a singleton by Integrations and resolved once every provider has
 * booted, so the container tags exist in every process. Integrations
 * registers its own providers from its service provider; a client extension
 * registers its own the same way, from a `callAfterResolving` callback.
 *
 * Registering a provider tags each adapter class with its consumer contract,
 * so a consumer module resolves `app()->tagged(Contract::class)` and picks
 * an adapter by its `key()` and `isAvailable()`, without importing this
 * module.
 */
final class ProviderRegistry
{
    /**
     * A provider key: snake_case, at most 50 characters (the column width).
     */
    private const string KEY_PATTERN = '/^[a-z][a-z0-9]*(?:_[a-z0-9]+)*$/';

    private const int MAX_KEY_LENGTH = 50;

    /**
     * Definitions keyed by provider key, in registration order.
     *
     * @var array<string, ProviderDefinition>
     */
    private array $providers = [];

    public function __construct(private readonly Container $container) {}

    /**
     * @throws InvalidArgumentException when a key is invalid or taken, a field key repeats, a plain field is named like a secret, an adapter does not implement its contract, the checker is not a `ConnectionChecker`, or the webhook handler is not a `WebhookHandler`
     */
    public function register(ProviderDefinition ...$providers): void
    {
        foreach ($providers as $provider) {
            $this->assertValid($provider);

            $this->providers[$provider->key] = $provider;

            foreach ($provider->capabilities as $capability => $adapter) {
                $this->container->tag([$adapter], $capability);
            }
        }
    }

    /**
     * @return array<string, ProviderDefinition>
     */
    public function all(): array
    {
        return $this->providers;
    }

    public function get(string $key): ?ProviderDefinition
    {
        return $this->providers[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->providers);
    }

    /**
     * The providers that serve a consumer contract.
     *
     * @param  class-string  $capability
     * @return list<ProviderDefinition>
     */
    public function providersWith(string $capability): array
    {
        return array_values(array_filter(
            $this->providers,
            fn (ProviderDefinition $provider): bool => array_key_exists($capability, $provider->capabilities),
        ));
    }

    /**
     * The adapters registered for a consumer contract, resolved from the
     * container: what `app()->tagged($capability)` returns to consumers.
     *
     * @template TCapability of object
     *
     * @param  class-string<TCapability>  $capability
     * @return list<TCapability>
     */
    public function adapters(string $capability): array
    {
        /** @var list<TCapability> $adapters */
        $adapters = iterator_to_array($this->container->tagged($capability), false);

        return $adapters;
    }

    /**
     * The provider's health checker, or null when it has none.
     */
    public function checkerFor(ProviderDefinition $provider): ?ConnectionChecker
    {
        if ($provider->checker === null) {
            return null;
        }

        $checker = $this->container->make($provider->checker);

        return $checker instanceof ConnectionChecker ? $checker : null;
    }

    /**
     * What runs the provider's sign-in, or null when the provider is unknown
     * or connects without one.
     */
    public function oauthFor(string $key): ?OAuthProvider
    {
        $class = $this->get($key)?->oauth;

        if ($class === null) {
            return null;
        }

        $oauth = $this->container->make($class);

        return $oauth instanceof OAuthProvider ? $oauth : null;
    }

    /**
     * The provider's webhook handler, or null when the provider is unknown or
     * sends no webhooks.
     */
    public function webhookHandlerFor(string $key): ?WebhookHandler
    {
        $class = $this->get($key)?->webhookHandler;

        if ($class === null) {
            return null;
        }

        $handler = $this->container->make($class);

        return $handler instanceof WebhookHandler ? $handler : null;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertValid(ProviderDefinition $provider): void
    {
        $key = $provider->key;

        if (preg_match(self::KEY_PATTERN, $key) !== 1 || strlen($key) > self::MAX_KEY_LENGTH) {
            throw new InvalidArgumentException("Provider key [{$key}] must be snake_case and at most ".self::MAX_KEY_LENGTH.' characters.');
        }

        if ($this->has($key)) {
            throw new InvalidArgumentException("Provider [{$key}] is already registered.");
        }

        foreach (array_filter([$provider, $provider->appForm()]) as $form) {
            $this->assertValidFields($form);
        }

        foreach ($provider->capabilities as $capability => $adapter) {
            if (! interface_exists($capability)) {
                throw new InvalidArgumentException("Capability [{$capability}] of provider [{$key}] must be an interface (the consumer's contract).");
            }

            if (! is_subclass_of($adapter, $capability)) {
                throw new InvalidArgumentException("Adapter [{$adapter}] of provider [{$key}] must implement [{$capability}].");
            }
        }

        if ($provider->checker !== null && ! is_subclass_of($provider->checker, ConnectionChecker::class)) {
            throw new InvalidArgumentException("Checker [{$provider->checker}] of provider [{$key}] must implement ".ConnectionChecker::class.'.');
        }

        if ($provider->webhookHandler !== null && ! is_subclass_of($provider->webhookHandler, WebhookHandler::class)) {
            throw new InvalidArgumentException("Webhook handler [{$provider->webhookHandler}] of provider [{$key}] must implement ".WebhookHandler::class.'.');
        }

        if ($provider->oauth !== null && ! is_subclass_of($provider->oauth, OAuthProvider::class)) {
            throw new InvalidArgumentException("Sign-in [{$provider->oauth}] of provider [{$key}] must implement ".OAuthProvider::class.'.');
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function assertValidFields(ProviderDefinition $form): void
    {
        $keys = array_map(fn (ProviderField $field): string => $field->key, $form->fields);

        if (count($keys) !== count(array_unique($keys))) {
            throw new InvalidArgumentException("Provider [{$form->key}] declares the same field twice.");
        }

        // Plain fields are shown on the page and written to the audit log.
        foreach ($form->settingFields() as $field) {
            if (RecordAudit::hasSecretName($field->key)) {
                throw new InvalidArgumentException("Field [{$field->key}] of provider [{$form->key}] is named like a secret, so it must be declared with secret: true.");
            }
        }
    }
}
