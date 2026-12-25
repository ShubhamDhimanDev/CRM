<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Http\SignInSession;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use App\Modules\Integrations\Queries\ProviderApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signing in at a provider with the client's own app (DES-0004 "OAuth
 * flow"): to the provider and back. What can be connected is chosen next, on
 * `Admin\ProviderAccountController`.
 */
class OAuthController extends Controller
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
        private readonly ProviderAddresses $addresses,
        private readonly SignInSession $signIn,
    ) {}

    public function redirect(string $provider): Response
    {
        Gate::authorize('create', IntegrationConnection::class);

        $oauth = $this->providers->oauthFor($provider);
        abort_if($oauth === null, 404);

        $app = $this->apps->for($provider);

        if ($app === null) {
            return $this->backToSetup($provider, 'error', __('Enter the details of the app first.'));
        }

        return Inertia::location($oauth->signInUrl($app, $this->addresses->redirectUri($provider), $this->signIn->start($provider)));
    }

    /**
     * The provider sends the administrator back here. A failure stores
     * nothing.
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        Gate::authorize('create', IntegrationConnection::class);

        $oauth = $this->providers->oauthFor($provider);
        abort_if($oauth === null, 404);

        $app = $this->apps->for($provider);

        if (! $this->signIn->finish($provider, $request->query('state')) || $app === null) {
            return $this->backToSetup($provider, 'error', __('This sign-in is no longer valid. Start again.'));
        }

        $code = $request->query('code');

        if (! is_string($code) || $code === '') {
            return $this->backToSetup($provider, 'info', __('The sign-in was cancelled. Nothing was connected.'));
        }

        try {
            $this->signIn->keep($provider, $oauth->exchangeCode($app, $this->addresses->redirectUri($provider), $code));
        } catch (IntegrationRequestFailed|OAuthRefused $exception) {
            return $this->backToSetup($provider, 'error', $exception->getMessage());
        }

        return to_route('integrations.accounts.index', ['provider' => $provider]);
    }

    private function backToSetup(string $provider, string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return to_route('integrations.apps.edit', ['provider' => $provider]);
    }
}
