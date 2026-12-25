<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectedAccount;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
use App\Modules\Integrations\Jobs\CheckConnectionHealth;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use App\Modules\Platform\Actions\RecordAudit;
use App\Modules\Platform\Data\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Connects the account an administrator chose after signing in at a provider
 * (DES-0004 "OAuth flow"), install-wide.
 *
 * There is one open connection per provider. Choosing again, for the same
 * account or another one, renews that connection, so it keeps working until
 * the new account is ready; an account that was replaced is released at the
 * provider. The lock is the one of `ConnectProvider`.
 *
 * Audited as `integrations.connection.connected`, or as `.updated` and
 * `.credentials_changed` when it was renewed. The caller authorises
 * `integrations.connection.manage`.
 */
class ConnectProviderAccount
{
    /**
     * Seconds to wait for another connect of the same provider to finish.
     */
    private const int LOCK_SECONDS = 10;

    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
        private readonly ReleaseProviderAccount $releaseProviderAccount,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  Credentials  $grant  The tokens of the sign-in
     *
     * @throws ValidationException when the account cannot be connected
     */
    public function handle(User $actor, string $provider, #[SensitiveParameter] Credentials $grant, string $accountId): IntegrationConnection
    {
        $definition = $this->providers->get($provider);
        $oauth = $this->providers->oauthFor($provider);
        $app = $this->apps->for($provider);

        if ($definition === null || $oauth === null || $app === null) {
            throw ValidationException::withMessages(['account' => __('Enter the details of the app first.')]);
        }

        try {
            $account = $oauth->connect($app, $grant, $accountId);
        } catch (IntegrationRequestFailed|OAuthRefused $exception) {
            throw ValidationException::withMessages(['account' => $exception->getMessage()]);
        }

        try {
            [$connection, $replaced] = Cache::lock("integrations:connect:{$provider}", self::LOCK_SECONDS)
                ->block(self::LOCK_SECONDS, fn (): array => DB::transaction(
                    fn (): array => $this->store($actor, $definition, $account),
                ));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['account' => __(':provider is being connected by someone else right now. Try again in a moment.', ['provider' => $definition->label])]);
        }

        if ($replaced !== null) {
            $this->releaseProviderAccount->handle($replaced);
        }

        if ($definition->checker !== null) {
            CheckConnectionHealth::dispatch($connection->id);
        }

        return $connection;
    }

    /**
     * @return array{IntegrationConnection, IntegrationConnection|null} The connection, and what it was when it held another account
     */
    private function store(User $actor, ProviderDefinition $definition, ConnectedAccount $account): array
    {
        $connection = IntegrationConnection::query()
            ->where('provider', $definition->key)
            ->whereNull('user_id')
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->latest('id')
            ->lockForUpdate()
            ->first();
        $previous = $connection === null ? null : clone $connection;
        $connection ??= new IntegrationConnection(['provider' => $definition->key, 'settings' => []]);

        $connection->fill([
            'label' => Str::limit($account->account->name, 97),
            'status' => ConnectionStatus::Active,
            'external_account_id' => $account->account->id,
            'token_expires_at' => $account->expiresAt,
            'last_success_at' => CarbonImmutable::now()->startOfSecond(),
            'last_error' => null,
            'connected_by' => $actor->id,
        ]);
        $connection->setCredentials($account->credentials);
        $connection->save();

        $audited = ['label', 'status', 'external_account_id'];
        $subjectLabel = "{$definition->label}: {$connection->label}";

        $this->recordAudit->handle(new AuditEntry(
            event: $previous === null ? 'integrations.connection.connected' : 'integrations.connection.updated',
            subject: $connection,
            subjectLabel: $subjectLabel,
            before: $previous === null ? [] : $previous->only($audited),
            after: $connection->only($audited),
            actorId: $actor->id,
        ));

        if ($previous === null) {
            return [$connection, null];
        }

        $this->recordAudit->handle(new AuditEntry(
            event: 'integrations.connection.credentials_changed',
            subject: $connection,
            subjectLabel: $subjectLabel,
            context: ['credential_fields_changed' => $account->credentials->keys()],
            actorId: $actor->id,
        ));

        if ($previous->status !== $connection->status) {
            DB::afterCommit(fn () => ConnectionStatusChanged::dispatch($connection->id, $connection->provider, $previous->status, $connection->status));
        }

        return [$connection, $previous->external_account_id === $connection->external_account_id ? null : $previous];
    }
}
