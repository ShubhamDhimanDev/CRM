<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Actions\ConnectUserAccount;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Http\SignInSession;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use App\Modules\Integrations\Queries\ProviderApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signing in at a provider with the client's own app (DES-0004 "OAuth
 * flow"): to the provider and back.
 *
 * An administrator connects a provider for the install and chooses next, on
 * `Admin\ProviderAccountController`, what to connect. Where each user
 * connects their own account (`ProviderDefinition::$perUser`), it is
 * connected at once and the user returns to the page they came from.
 */
class OAuthController extends Controller
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
        private readonly ProviderAddresses $addresses,
        private readonly SignInSession $signIn,
        private readonly ConnectUserAccount $connectUserAccount,
    ) {}

    public function redirect(string $provider): Response
    {
        $this->authorizeFor($provider);

        $oauth = $this->providers->oauthFor($provider);
        abort_if($oauth === null, 404);

        $app = $this->apps->for($provider);

        if ($app === null) {
            return $this->back($provider, 'error', __('Enter the details of the app first.'));
        }

        $state = $this->signIn->start($provider);

        return Inertia::location($oauth->signInUrl($app, $this->addresses->redirectUri($provider), $state, $this->signIn->verifier($provider)));
    }

    /**
     * The provider sends them back here. A failure stores nothing.
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        $this->authorizeFor($provider);

        $oauth = $this->providers->oauthFor($provider);
        abort_if($oauth === null, 404);

        $app = $this->apps->for($provider);

        if (! $this->signIn->finish($provider, $request->query('state')) || $app === null) {
            return $this->back($provider, 'error', __('This sign-in is no longer valid. Start again.'));
        }

        $code = $request->query('code');

        if (! is_string($code) || $code === '') {
            return $this->back($provider, 'info', __('The sign-in was cancelled. Nothing was connected.'));
        }

        try {
            $grant = $oauth->exchangeCode($app, $this->addresses->redirectUri($provider), $code, $this->signIn->verifier($provider));

            if ($this->providers->get($provider)?->perUser === true) {
                return $this->connectOwn($request, $provider, $grant);
            }

            $this->signIn->keep($provider, $grant);
        } catch (IntegrationRequestFailed|OAuthRefused $exception) {
            return $this->back($provider, 'error', $exception->getMessage());
        }

        return to_route('integrations.accounts.index', ['provider' => $provider]);
    }

    /**
     * @throws IntegrationRequestFailed
     * @throws OAuthRefused
     */
    private function connectOwn(Request $request, string $provider, #[SensitiveParameter] Credentials $grant): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $connection = $this->connectUserAccount->handle($user, $provider, $grant);
        } catch (ValidationException $exception) {
            return $this->back($provider, 'error', $exception->getMessage());
        }

        return $this->back($provider, 'success', __(':label connected.', ['label' => $connection->label]));
    }

    /**
     * An account for the install takes the right to manage connections; the
     * user's own the permission its provider names.
     */
    private function authorizeFor(string $provider): void
    {
        $definition = $this->providers->get($provider);

        if ($definition?->perUser === true) {
            abort_if($definition->permission === null, 404);
            Gate::authorize($definition->permission);

            return;
        }

        Gate::authorize('create', IntegrationConnection::class);
    }

    private function back(string $provider, string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);
        $ownPage = $this->providers->get($provider)?->ownPage;

        return $ownPage === null ? to_route('integrations.apps.edit', ['provider' => $provider]) : to_route($ownPage);
    }
}
