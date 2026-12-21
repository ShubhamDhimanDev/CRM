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
        $definition = $this->providers->get($provider);

        if ($definition === null
            || ! $this->modules->isEnabled(IntegrationsModule::key())
            || ($definition->module !== null && ! $this->modules->isEnabled($definition->module))) {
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
}
