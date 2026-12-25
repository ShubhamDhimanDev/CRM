<?php

namespace App\Modules\Integrations\Queries;

use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Models\IntegrationApp;

/**
 * The client's developer app at a provider (DES-0004 I2).
 */
class ProviderApp
{
    public function __construct(private readonly ProviderRegistry $providers) {}

    /**
     * The app with every required value, or null: without one of them the
     * provider can be neither connected nor called. It is also found while a
     * module is switched off, because webhooks are still verified then.
     */
    public function for(string $provider): ?IntegrationApp
    {
        $app = IntegrationApp::query()->where('provider', $provider)->first();
        $form = $this->providers->get($provider)?->appForm();

        if ($app === null || $form === null) {
            return null;
        }

        $secrets = $app->secrets();

        foreach ($form->fields as $field) {
            if ($field->required && ! ($field->secret ? $secrets->has($field->key) : $app->setting($field->key) !== null)) {
                return null;
            }
        }

        return $app;
    }
}
