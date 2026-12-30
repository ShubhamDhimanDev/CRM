<?php

namespace App\Modules\Integrations\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Actions\ConnectProviderAccount;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderAccount;
use App\Modules\Integrations\Http\SignInSession;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Choosing what to connect after a sign-in at a provider, such as one of the
 * person's Facebook pages. Works for 30 minutes after the sign-in.
 */
class ProviderAccountController extends Controller
{
    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
        private readonly SignInSession $signIn,
    ) {}

    public function index(string $provider): Response|RedirectResponse
    {
        Gate::authorize('create', IntegrationConnection::class);

        $definition = $this->providers->get($provider);
        $oauth = $this->providers->oauthFor($provider);
        abort_if($definition === null || $oauth === null || $definition->perUser, 404);

        $app = $this->apps->for($provider);
        $grant = $this->signIn->grant($provider);

        if ($app === null || $grant === null) {
            return $this->startAgain($provider, __('This sign-in is no longer valid. Start again.'));
        }

        try {
            $accounts = $oauth->accounts($app, $grant);
        } catch (IntegrationRequestFailed|OAuthRefused $exception) {
            return $this->startAgain($provider, $exception->getMessage());
        }

        return Inertia::render('integrations/admin/accounts', [
            'provider' => ['key' => $definition->key, 'label' => $definition->label, 'accountNoun' => $definition->accountNoun],
            'accounts' => array_map(fn (ProviderAccount $account): array => $account->toArray(), $accounts),
            'connectedId' => IntegrationConnection::query()
                ->where('provider', $provider)
                ->whereNull('user_id')
                ->latest('id')
                ->first()
                ?->openAccountId(),
        ]);
    }

    public function store(Request $request, string $provider, ConnectProviderAccount $connectProviderAccount): RedirectResponse
    {
        Gate::authorize('create', IntegrationConnection::class);
        abort_if($this->providers->oauthFor($provider) === null || $this->providers->get($provider)?->perUser === true, 404);

        /** @var array{account: string} $data */
        $data = $request->validate(['account' => ['required', 'string', 'max:191']]);
        $grant = $this->signIn->grant($provider);
        $user = $request->user();

        if ($grant === null || ! $user instanceof User) {
            return $this->startAgain($provider, __('This sign-in is no longer valid. Start again.'));
        }

        $connection = $connectProviderAccount->handle($user, $provider, $grant, $data['account']);
        $this->signIn->forget($provider);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':label connected.', ['label' => $connection->label])]);

        return to_route('integrations.connections.index');
    }

    private function startAgain(string $provider, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return to_route('integrations.apps.edit', ['provider' => $provider]);
    }
}
