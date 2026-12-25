<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderApp;

/**
 * Tells a provider that an account is no longer connected (DES-0004 "OAuth
 * flow", step 4), for example so a page stops sending its leads. Best
 * effort: when the provider refuses, whatever it still sends is ignored,
 * because the account is not connected here.
 */
class ReleaseProviderAccount
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
    ) {}

    /**
     * @return bool|null Whether the provider did it; null when there is nothing to tell it
     */
    public function handle(IntegrationConnection $connection): ?bool
    {
        $oauth = $this->providers->oauthFor($connection->provider);

        if ($oauth === null) {
            return null;
        }

        $app = $this->apps->for($connection->provider);

        if ($app === null) {
            return false;
        }

        try {
            $oauth->disconnect($app, $connection);

            return true;
        } catch (IntegrationRequestFailed) {
            // `CallProvider` has logged it.
            return false;
        }
    }
}
