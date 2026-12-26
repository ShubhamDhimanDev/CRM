<?php

namespace App\Modules\Integrations\Actions;

use App\Models\User;
use App\Modules\Communications\Actions\ConnectMailbox;
use App\Modules\Communications\Contracts\MailboxProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectedAccount;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderDefinition;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Events\ConnectionStatusChanged;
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
 * Connects the account a user signed in with as their own (DES-0012
 * "Connecting", E8). The counterpart of `ConnectProviderAccount`, which
 * connects one account for the whole install.
 *
 * A user has one open connection per provider; signing in again renews it.
 * The same account keeps its permission at the provider, which would end for
 * the new sign-in too; one that was replaced is released.
 *
 * The caller authorises the permission of the provider
 * (`ProviderDefinition::$permission`).
 */
class ConnectUserAccount
{
    /**
     * Seconds to wait for another connect of the same provider to finish.
     */
    private const int LOCK_SECONDS = 10;

    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly ProviderApp $apps,
        private readonly ConnectMailbox $connectMailbox,
        private readonly ReleaseProviderAccount $releaseProviderAccount,
        private readonly RecordAudit $recordAudit,
    ) {}

    /**
     * @param  Credentials  $grant  The tokens of the sign-in
     *
     * @throws IntegrationRequestFailed
     * @throws OAuthRefused when the provider names no account
     * @throws ValidationException when the account cannot be connected
     */
    public function handle(User $user, string $provider, #[SensitiveParameter] Credentials $grant): IntegrationConnection
    {
        $definition = $this->providers->get($provider);
        $oauth = $this->providers->oauthFor($provider);
        $app = $this->apps->for($provider);

        if ($definition?->perUser !== true || $oauth === null || $app === null) {
            throw ValidationException::withMessages(['account' => __('This service is not set up yet.')]);
        }

        $chosen = $oauth->accounts($app, $grant)[0] ?? throw new OAuthRefused(__('No account was found for this sign-in.'));
        $account = $oauth->connect($app, $grant, $chosen->id);

        try {
            [$connection, $replaced] = Cache::lock("integrations:connect:{$provider}", self::LOCK_SECONDS)
                ->block(self::LOCK_SECONDS, fn (): array => DB::transaction(
                    fn (): array => $this->store($user, $definition, $account),
                ));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['account' => __('Somebody else is connecting right now. Try again in a moment.')]);
        }

        if ($replaced !== null) {
            $this->releaseProviderAccount->handle($replaced);
        }

        return $connection;
    }

    /**
     * @return array{IntegrationConnection, IntegrationConnection|null} The connection, and what it was when it held another account
     */
    private function store(User $user, ProviderDefinition $definition, ConnectedAccount $account): array
    {
        $connection = IntegrationConnection::query()
            ->where('provider', $definition->key)
            ->where('user_id', $user->id)
            ->where('status', '!=', ConnectionStatus::Disconnected)
            ->latest('id')
            ->lockForUpdate()
            ->first();
        $previous = $connection === null ? null : clone $connection;
        $connection ??= new IntegrationConnection(['provider' => $definition->key, 'user_id' => $user->id, 'settings' => []]);

        $connection->fill([
            'label' => Str::limit($account->account->name, 97),
            'status' => ConnectionStatus::Active,
            'external_account_id' => $account->account->id,
            'token_expires_at' => $account->expiresAt,
            'last_success_at' => CarbonImmutable::now()->startOfSecond(),
            'last_error' => null,
            'connected_by' => $user->id,
        ]);
        $connection->setCredentials($account->credentials);
        $connection->save();

        $audited = ['label', 'status', 'external_account_id'];

        $this->recordAudit->handle(new AuditEntry(
            event: $previous === null ? 'integrations.connection.connected' : 'integrations.connection.updated',
            subject: $connection,
            subjectLabel: "{$definition->label}: {$connection->label}",
            before: $previous === null ? [] : $previous->only($audited),
            after: $connection->only($audited),
            actorId: $user->id,
        ));

        if (array_key_exists(MailboxProvider::class, $definition->capabilities)) {
            $this->connectMailbox->handle($user, $definition->key, $account->account->id);
        }

        if ($previous !== null && $previous->status !== $connection->status) {
            DB::afterCommit(fn () => ConnectionStatusChanged::dispatch($connection->id, $connection->provider, $previous->status, $connection->status));
        }

        $isReplaced = $previous !== null && $previous->external_account_id !== $connection->external_account_id;

        return [$connection, $isReplaced ? $previous : null];
    }
}
