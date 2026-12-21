<?php

namespace App\Modules\Integrations\Queries;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Contracts\ModuleRegistry;

/**
 * The connection an adapter works with, or null when the adapter is not
 * available (DES-0004 "Contracts and adapters": `isAvailable()` means
 * "connection active and owning module enabled", plus I6).
 *
 * Null when Integrations is switched off, the provider is not registered,
 * the consumer module the provider serves is disabled, or the provider has
 * no `active` connection (install-wide, or the given user's own) whose
 * secrets can be read.
 */
class ActiveConnection
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly ProviderRegistry $providers,
    ) {}

    /**
     * @param  int|null  $userId  The owner of a per-user connection; null for the install-wide one
     */
    public function for(string $provider, ?int $userId = null): ?IntegrationConnection
    {
        if (! $this->isSwitchedOn($provider)) {
            return null;
        }

        $connection = IntegrationConnection::query()
            ->where('provider', $provider)
            ->where('user_id', $userId)
            ->where('status', ConnectionStatus::Active)
            ->latest('id')
            ->first();

        return $connection?->hasUnreadableCredentials() === true ? null : $connection;
    }

    public function exists(string $provider, ?int $userId = null): bool
    {
        return $this->for($provider, $userId) !== null;
    }

    /**
     * Whether the provider is registered, and Integrations and the consumer
     * module it serves are enabled.
     */
    public function isSwitchedOn(string $provider): bool
    {
        $definition = $this->providers->get($provider);

        return $definition !== null
            && $this->modules->isEnabled(IntegrationsModule::key())
            && ($definition->module === null || $this->modules->isEnabled($definition->module));
    }

    /**
     * The install-wide connection whose signing secret verifies an inbound
     * webhook. Unlike `for()` it is also found while a module is switched off
     * or the last check failed: the provider keeps sending, and the calls are
     * genuine. Null once disconnected, or when its secrets cannot be read.
     */
    public function forWebhook(string $provider): ?IntegrationConnection
    {
        $connection = IntegrationConnection::query()
            ->where('provider', $provider)
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->latest('id')
            ->first();

        return $connection?->hasUnreadableCredentials() === true ? null : $connection;
    }
}
