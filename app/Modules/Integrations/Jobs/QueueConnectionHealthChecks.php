<?php

namespace App\Modules\Integrations\Jobs;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Contracts\ModuleRegistry;
use App\Modules\Platform\Enums\QueueName;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The hourly health sweep (DES-0004 "Health"), scheduled by Integrations:
 * queues one `CheckConnectionHealth` per checkable connection of a provider
 * that has a checker: `active`, `error`, and `pending` too, so a connection
 * whose first check was lost or skipped does not stay on "Checking". Does
 * nothing while Integrations is switched off.
 */
class QueueConnectionHealthChecks implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue(QueueName::Integrations->value);
    }

    public function handle(ModuleRegistry $modules, ProviderRegistry $providers): void
    {
        if (! $modules->isEnabled(IntegrationsModule::key())) {
            return;
        }

        $checked = array_keys(array_filter(
            $providers->all(),
            fn (ProviderDefinition $provider): bool => $provider->checker !== null,
        ));

        if ($checked === []) {
            return;
        }

        IntegrationConnection::query()
            ->select('id')
            ->whereIn('provider', $checked)
            ->whereIn('status', array_filter(ConnectionStatus::cases(), fn (ConnectionStatus $status): bool => $status->isCheckable()))
            ->lazyById()
            ->each(fn (IntegrationConnection $connection) => CheckConnectionHealth::dispatch($connection->id));
    }
}
