<?php

namespace App\Modules\Integrations\Adapters\Xero;

use App\Modules\Integrations\Contracts\OAuthProvider;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Data\ConnectedAccount;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderAccount;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * Connects one Xero organisation through the client's own Xero app (#51).
 */
class XeroOAuth implements OAuthProvider
{
    /**
     * The scopes for apps made since March 2026. Credit notes belong to
     * invoices, refunds to payments; the settings are only read.
     */
    private const array SCOPES = ['accounting.invoices', 'accounting.payments', 'accounting.contacts', 'accounting.settings.read'];

    /**
     * Without it Xero gives no refresh token.
     */
    private const string OFFLINE = 'offline_access';

    public function __construct(private readonly XeroApi $xero) {}

    /**
     * What the administrator copies from the client's Xero app.
     *
     * @return list<ProviderField>
     */
    public static function appFields(): array
    {
        return [
            new ProviderField('client_id', 'Client ID', help: 'In your Xero app under Configuration.'),
            new ProviderField('client_secret', 'Client secret', secret: true, help: 'Xero shows it once, when you generate it.'),
        ];
    }

    /**
     * What the client does at Xero.
     *
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Sign in to developer.xero.com with a Xero user who may manage your organisation, and add a new app of the type Web app.',
            'Enter the sign-in address below as its redirect URI.',
            'Under Configuration generate a client secret. Copy the client ID and the secret into the fields below and save them.',
            'Connect Xero on this page and choose your organisation. To try it out first, choose the Demo Company.',
            'Then choose the accounts and tax rates under Accounting sync and switch the sync on. Nothing is sent before that.',
        ];
    }

    /**
     * Xero describes a verifier only for apps without a secret, so none is
     * sent; the state and the secret protect this sign-in.
     */
    public function signInUrl(IntegrationApp $app, string $redirectUri, string $state, #[SensitiveParameter] string $verifier): string
    {
        return 'https://login.xero.com/identity/connect/authorize?'.Arr::query([
            'response_type' => 'code',
            'client_id' => (string) $app->setting('client_id'),
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', [self::OFFLINE, ...self::SCOPES]),
            'state' => $state,
        ]);
    }

    public function exchangeCode(IntegrationApp $app, string $redirectUri, #[SensitiveParameter] string $code, #[SensitiveParameter] string $verifier): Credentials
    {
        $answer = $this->xero->tokens($app, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ], userIsWaiting: true);

        $granted = $answer->json('scope');

        if (is_string($granted) && array_diff(self::SCOPES, explode(' ', $granted)) !== []) {
            throw new OAuthRefused(__('Xero did not give every permission the CRM needs. Connect again and allow them.'));
        }

        return new Credentials([
            'access_token' => $this->text($answer->json('access_token')),
            'refresh_token' => $this->text($answer->json('refresh_token')),
            'expires_at' => (string) CarbonImmutable::now()->addSeconds((int) $answer->json('expires_in', 1800))->getTimestamp(),
        ]);
    }

    /**
     * The organisations the person allowed.
     */
    public function accounts(IntegrationApp $app, #[SensitiveParameter] Credentials $grant): array
    {
        return array_map(
            fn (array $organisation): ProviderAccount => new ProviderAccount($organisation['tenantId'], $organisation['tenantName']),
            $this->organisations($this->text($grant->get('access_token'))),
        );
    }

    public function connect(IntegrationApp $app, #[SensitiveParameter] Credentials $grant, string $accountId): ConnectedAccount
    {
        $account = array_find($this->accounts($app, $grant), fn (ProviderAccount $account): bool => $account->id === $accountId);

        if ($account === null) {
            throw new OAuthRefused(__('Choose an organisation from the list.'));
        }

        return new ConnectedAccount(
            $account,
            $grant->only(['access_token', 'refresh_token']),
            CarbonImmutable::createFromTimestamp((int) $grant->get('expires_at')),
        );
    }

    /**
     * Only this organisation: taking back the whole sign-in would also end
     * the connection to one that replaced it.
     */
    public function disconnect(IntegrationApp $app, IntegrationConnection $connection): void
    {
        $token = $this->xero->lastToken($app, $connection);

        if ($token === null) {
            return;
        }

        foreach ($this->organisations($token) as $organisation) {
            if ($organisation['tenantId'] === $connection->external_account_id) {
                $this->xero->callWith($token, fn (PendingRequest $http): Response => $http->delete('connections/'.rawurlencode($organisation['id'])), userIsWaiting: true, connection: $connection);
            }
        }
    }

    /**
     * @return list<array{id: string, tenantId: string, tenantName: string}>
     */
    private function organisations(#[SensitiveParameter] string $token): array
    {
        $answer = $this->xero->callWith($token, fn (PendingRequest $http): Response => $http->get('connections'), userIsWaiting: true)->json();
        $organisations = [];

        foreach (is_array($answer) ? $answer : [] as $connection) {
            if (is_array($connection)
                && ($connection['tenantType'] ?? null) === 'ORGANISATION'
                && is_string($connection['id'] ?? null)
                && is_string($connection['tenantId'] ?? null)) {
                $organisations[] = [
                    'id' => $connection['id'],
                    'tenantId' => $connection['tenantId'],
                    'tenantName' => is_string($connection['tenantName'] ?? null) ? $connection['tenantName'] : $connection['tenantId'],
                ];
            }
        }

        return $organisations;
    }

    /**
     * @throws OAuthRefused
     */
    private function text(#[SensitiveParameter] mixed $token): string
    {
        return is_string($token) && $token !== '' ? $token : throw new OAuthRefused(__('Xero sent no token. Connect again.'));
    }
}
