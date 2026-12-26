<?php

namespace App\Modules\Integrations\Adapters\Google;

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
 * Connects a user's own Google Workspace mailbox through the client's own
 * Google app (DES-0012 E1, E2): reading and sending, never changing or
 * deleting.
 */
class GoogleWorkspaceOAuth implements OAuthProvider
{
    private const array SCOPES = [
        'https://www.googleapis.com/auth/gmail.readonly',
        'https://www.googleapis.com/auth/gmail.send',
    ];

    public function __construct(private readonly GoogleApi $google) {}

    /**
     * What the administrator copies from the client's Google app.
     *
     * @return list<ProviderField>
     */
    public static function appFields(): array
    {
        return [
            new ProviderField('client_id', 'Client ID', help: 'Ends with apps.googleusercontent.com.'),
            new ProviderField('client_secret', 'Client secret', secret: true, help: 'Google shows it once, when you create the client.'),
        ];
    }

    /**
     * What the client does in their Google Cloud project.
     *
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Sign in to console.cloud.google.com with an administrator account of your Google Workspace and create a project for the CRM.',
            'Enable the Gmail API for the project.',
            'Set up the Google Auth Platform with the audience Internal. Then only people of your own Workspace can connect, and Google does not need to review the app.',
            'Under Data access add the scopes gmail.readonly and gmail.send.',
            'Create a client of the type Web application and enter the sign-in address below as an authorised redirect URI.',
            'Copy the client ID and the client secret into the fields below and save them.',
            'Tell your team: each person connects their own mailbox under Settings, Mailbox.',
        ];
    }

    public function signInUrl(IntegrationApp $app, string $redirectUri, string $state, #[SensitiveParameter] string $verifier): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.Arr::query([
            'client_id' => (string) $app->setting('client_id'),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, binary: true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            // Google gives a refresh token only when it asks for consent.
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
        ]);
    }

    public function exchangeCode(IntegrationApp $app, string $redirectUri, #[SensitiveParameter] string $code, #[SensitiveParameter] string $verifier): Credentials
    {
        $answer = $this->google->tokens($app, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $verifier,
            'redirect_uri' => $redirectUri,
        ], userIsWaiting: true);

        $granted = $answer->json('scope');

        if (array_diff(self::SCOPES, explode(' ', is_string($granted) ? $granted : '')) !== []) {
            throw new OAuthRefused(__('Google did not give both permissions. Connect again and allow reading and sending emails.'));
        }

        return new Credentials([
            'access_token' => $this->text($answer->json('access_token')),
            'refresh_token' => $this->text($answer->json('refresh_token')),
            'expires_at' => (string) CarbonImmutable::now()->addSeconds((int) $answer->json('expires_in', 3600))->getTimestamp(),
        ]);
    }

    /**
     * The mailbox of the person who signed in.
     */
    public function accounts(IntegrationApp $app, #[SensitiveParameter] Credentials $grant): array
    {
        $address = $this->google->gmailWith(
            $this->text($grant->get('access_token')),
            fn (PendingRequest $http): Response => $http->get('gmail/v1/users/me/profile'),
            userIsWaiting: true,
        )->json('emailAddress');

        if (! is_string($address) || $address === '') {
            throw new OAuthRefused(__('Google did not name the mailbox. Connect again.'));
        }

        $address = mb_strtolower($address);

        return [new ProviderAccount($address, $address)];
    }

    public function connect(IntegrationApp $app, #[SensitiveParameter] Credentials $grant, string $accountId): ConnectedAccount
    {
        return new ConnectedAccount(
            new ProviderAccount($accountId, $accountId),
            $grant->only(['access_token', 'refresh_token']),
            CarbonImmutable::createFromTimestamp((int) $grant->get('expires_at')),
        );
    }

    public function disconnect(IntegrationApp $app, IntegrationConnection $connection): void
    {
        $token = $connection->secrets()->get('refresh_token');

        if ($token !== null) {
            $this->google->revoke($token, $connection);
        }
    }

    /**
     * @throws OAuthRefused
     */
    private function text(#[SensitiveParameter] mixed $token): string
    {
        return is_string($token) && $token !== '' ? $token : throw new OAuthRefused(__('Google sent no token. Connect again.'));
    }
}
