<?php

namespace App\Modules\Integrations\Queries;

use App\Modules\Integrations\Data\ProviderDefinition;

/**
 * The addresses the client enters in their own app at a provider. They come
 * from `APP_URL`, not from the current request, because the provider compares
 * them letter by letter.
 */
class ProviderAddresses
{
    /**
     * Where the provider sends the administrator back to after the sign-in.
     */
    public function redirectUri(string $provider): string
    {
        return $this->absolute(route('integrations.oauth.callback', ['provider' => $provider], absolute: false));
    }

    public function webhookUrl(ProviderDefinition $provider): ?string
    {
        return $provider->webhookHandler === null
            ? null
            : $this->urlFor($provider->key);
    }

    /**
     * Where a provider sends its webhooks, by its key.
     */
    public function urlFor(string $provider): string
    {
        return $this->absolute(route('integrations.webhooks.store', ['provider' => $provider], absolute: false));
    }

    private function absolute(string $path): string
    {
        return rtrim((string) config('app.url'), '/').$path;
    }
}
