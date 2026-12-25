<?php

namespace App\Modules\Integrations\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Integrations\Actions\ConnectProvider;
use App\Modules\Integrations\Actions\DisconnectProvider;
use App\Modules\Integrations\Actions\UpdateConnection;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Http\Requests\Admin\StoreConnectionRequest;
use App\Modules\Integrations\Http\Requests\Admin\UpdateConnectionRequest;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderAddresses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The connections admin page (DES-0004 "Authorization & tenancy",
 * `/admin/integrations/connections`): every connection with its status and
 * last check time, the installed providers with their connect forms, and
 * the connect, change, check and disconnect actions.
 *
 * Secrets never reach the page: a connection lists its secret fields with
 * `isSet` only. A connection whose stored secrets cannot be read is shown as
 * an error that asks for them again.
 */
class ConnectionController extends Controller
{
    /**
     * Connections per page.
     */
    private const int PER_PAGE = 25;

    public function index(Request $request, ProviderRegistry $providers, ProviderAddresses $addresses): Response
    {
        Gate::authorize('viewAny', IntegrationConnection::class);

        $connections = IntegrationConnection::query()
            ->select(['id', 'provider', 'user_id', 'label', 'status', 'credentials', 'settings', 'external_account_id', 'last_success_at', 'last_error_at', 'last_error', 'created_at'])
            ->with('user:id,name')
            ->orderByRaw('case when status = ? then 1 else 0 end', [ConnectionStatus::Disconnected->value])
            ->orderBy('provider')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (IntegrationConnection $connection): array => $this->connectionProps($connection, $providers->get($connection->provider)));

        $connected = IntegrationConnection::query()
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->distinct()
            ->pluck('provider')
            ->all();

        $user = $request->user();

        return Inertia::render('integrations/admin/connections', [
            'connections' => $connections,
            'providers' => array_values(array_map(fn (ProviderDefinition $provider): array => [
                ...$provider->toArray(),
                'isConnected' => in_array($provider->key, $connected, true),
                'setupSteps' => array_map(fn (string $step): string => __($step), $provider->setupSteps),
                'webhookUrl' => $addresses->webhookUrl($provider),
            ], $providers->all())),
            'can' => [
                'manage' => $user instanceof User && $user->can('create', IntegrationConnection::class),
            ],
        ]);
    }

    public function store(StoreConnectionRequest $request, ConnectProvider $connectProvider): RedirectResponse
    {
        $connection = $connectProvider->handle(
            $this->actor($request),
            $request->string('provider')->toString(),
            $request->string('label')->toString(),
            $request->settings(),
            $request->credentials(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':label connected.', ['label' => $connection->label])]);

        return to_route('integrations.connections.index');
    }

    public function update(UpdateConnectionRequest $request, IntegrationConnection $connection, UpdateConnection $updateConnection): RedirectResponse
    {
        $connection = $updateConnection->handle(
            $this->actor($request),
            $connection,
            $request->string('label')->toString(),
            $request->settings(),
            $request->credentials(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':label saved.', ['label' => $connection->label])]);

        return to_route('integrations.connections.index');
    }

    /**
     * Queues a health check now; the page shows the result on its next visit.
     */
    public function check(IntegrationConnection $connection): RedirectResponse
    {
        Gate::authorize('check', $connection);

        if ($connection->status->isCheckable()) {
            CheckConnectionHealth::dispatch($connection->id);
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Checking :label. Refresh the page in a moment to see the result.', ['label' => $connection->label])]);
        }

        return to_route('integrations.connections.index');
    }

    /**
     * Disconnects the provider: its secrets are deleted.
     */
    public function destroy(Request $request, IntegrationConnection $connection, DisconnectProvider $disconnectProvider): RedirectResponse
    {
        Gate::authorize('delete', $connection);

        if ($disconnectProvider->handle($this->actor($request), $connection)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __(':label disconnected.', ['label' => $connection->label])]);
        }

        return to_route('integrations.connections.index');
    }

    /**
     * One connection for the page. The secret fields carry `isSet` only.
     *
     * @return array<string, mixed>
     */
    private function connectionProps(IntegrationConnection $connection, ?ProviderDefinition $provider): array
    {
        $secrets = $connection->secrets();
        $settings = $connection->settings ?? [];
        $needsCredentials = $connection->hasUnreadableCredentials();
        $status = $needsCredentials ? ConnectionStatus::Error : $connection->status;

        return [
            'id' => $connection->id,
            'provider' => $connection->provider,
            'providerLabel' => $provider->label ?? $connection->provider,
            'isInstalled' => $provider !== null,
            'label' => $connection->label,
            'status' => $status->value,
            'statusLabel' => $status->label(),
            'owner' => $connection->user === null ? null : ['id' => $connection->user->id, 'name' => $connection->user->name],
            'externalAccountId' => $connection->external_account_id,
            'settings' => $provider === null ? [] : array_map(
                fn (ProviderField $field): array => ['key' => $field->key, 'label' => $field->label, 'value' => $settings[$field->key] ?? null],
                $provider->settingFields(),
            ),
            'credentials' => $provider === null ? [] : array_map(
                fn (ProviderField $field): array => ['key' => $field->key, 'label' => $field->label, 'isSet' => $secrets->has($field->key)],
                $provider->secretFields(),
            ),
            'needsCredentials' => $needsCredentials,
            'canCheck' => $provider?->checker !== null && ! $needsCredentials && $connection->status->isCheckable(),
            'lastCheckedAt' => $connection->lastCheckedAt()?->toIso8601String(),
            'lastError' => match (true) {
                $needsCredentials => IntegrationConnection::unreadableCredentialsMessage(),
                in_array($status, [ConnectionStatus::Active, ConnectionStatus::Pending], true) => null,
                default => $connection->last_error,
            },
            'connectedAt' => $connection->created_at?->toIso8601String(),
        ];
    }

    private function actor(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
