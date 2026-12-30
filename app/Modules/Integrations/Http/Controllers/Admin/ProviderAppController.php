<?php

namespace App\Modules\Integrations\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Actions\SaveProviderApp;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Http\Requests\Admin\UpdateProviderAppRequest;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use App\Modules\Integrations\Queries\ProviderApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Setting up a provider that is connected by signing in, such as Meta: the
 * steps in the client's own developer app, the addresses to enter there, the
 * app's details and the sign-in.
 */
class ProviderAppController extends Controller
{
    public function edit(string $provider, ProviderRegistry $providers, ProviderApp $apps, ProviderAddresses $addresses): Response
    {
        Gate::authorize('create', IntegrationConnection::class);

        $definition = $providers->get($provider);
        abort_if($definition?->appForm() === null, 404);

        return Inertia::render('integrations/admin/setup', [
            'provider' => ['key' => $definition->key, 'label' => $definition->label, 'description' => $definition->description, 'accountNoun' => $definition->accountNoun],
            'steps' => array_map(fn (string $step): string => __($step), $definition->setupSteps),
            'fields' => $this->fields($definition),
            'redirectUri' => $addresses->redirectUri($definition->key),
            'webhookUrl' => $addresses->webhookUrl($definition),
            'canConnect' => $definition->oauth !== null && $apps->for($definition->key) !== null,
            'connectedUsers' => $definition->perUser ? IntegrationConnection::query()
                ->where('provider', $definition->key)
                ->where('status', ConnectionStatus::Active)
                ->count() : null,
            'connection' => $this->connection($definition),
        ]);
    }

    public function update(UpdateProviderAppRequest $request, string $provider, SaveProviderApp $saveProviderApp): RedirectResponse
    {
        $user = $request->user();
        $saveProviderApp->handle($user instanceof User ? $user : null, $provider, $request->settings(), $request->credentials());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('The app details are saved.')]);

        return to_route('integrations.apps.edit', ['provider' => $provider]);
    }

    /**
     * The fields of the app with their values; of a secret only whether it
     * is set.
     *
     * @return list<array<string, mixed>>
     */
    private function fields(ProviderDefinition $provider): array
    {
        $app = IntegrationApp::query()->where('provider', $provider->key)->first();
        $secrets = $app?->secrets();

        return array_map(fn (ProviderField $field): array => [
            ...$field->toArray(),
            'value' => $field->secret ? null : $app?->setting($field->key),
            'isSet' => $field->secret ? $secrets?->has($field->key) === true : $app?->setting($field->key) !== null,
        ], $provider->appFields);
    }

    /**
     * The open connection, or null.
     *
     * @return array{label: string, status: string, statusLabel: string}|null
     */
    private function connection(ProviderDefinition $provider): ?array
    {
        $connection = IntegrationConnection::query()
            ->where('provider', $provider->key)
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->latest('id')
            ->first();

        if ($connection === null) {
            return null;
        }

        $status = $connection->hasUnreadableCredentials() ? ConnectionStatus::Error : $connection->status;

        return ['label' => $connection->label, 'status' => $status->value, 'statusLabel' => $status->label()];
    }
}
