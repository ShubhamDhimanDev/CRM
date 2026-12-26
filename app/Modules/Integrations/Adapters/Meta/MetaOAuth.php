<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Contracts\OAuthProvider;
use App\Modules\Integrations\Contracts\OAuthRefused;
use App\Modules\Integrations\Data\ConnectedAccount;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Data\ProviderAccount;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Support\Arr;
use SensitiveParameter;

/**
 * Connects a Facebook page through the client's own Meta app (#8): the
 * administrator signs in, chooses a page, and the page sends its leads,
 * those of Instagram ads included.
 *
 * Only the page's own token is stored. It comes from a long-lived user
 * token, so it does not expire; it ends when the person changes their
 * password, removes the app or loses their role on the page.
 */
class MetaOAuth implements OAuthProvider
{
    /**
     * The webhook field of new leads.
     */
    public const string LEADS = 'leadgen';

    /**
     * Without these no lead arrives.
     */
    public const array NEEDED_PERMISSIONS = ['pages_show_list', 'pages_manage_metadata', 'leads_retrieval'];

    /**
     * The others name the ad and the campaign of a lead, list the page's
     * forms and find pages that belong to a business portfolio.
     */
    private const array PERMISSIONS = [...self::NEEDED_PERMISSIONS, 'pages_read_engagement', 'pages_manage_ads', 'ads_management', 'business_management'];

    /**
     * 100 pages each.
     */
    private const int MAX_ACCOUNT_REQUESTS = 10;

    public function __construct(private readonly MetaGraph $graph) {}

    /**
     * What the administrator copies from the client's Meta app.
     *
     * @return list<ProviderField>
     */
    public static function appFields(): array
    {
        return [
            new ProviderField('app_id', 'App ID', help: 'In your Meta app under App settings, Basic.'),
            new ProviderField('app_secret', 'App secret', secret: true, help: 'In your Meta app under App settings, Basic.'),
            new ProviderField('webhook_verify_token', 'Webhook verify token', secret: true, help: 'A word of your own. Enter the same one in your Meta app with the webhook address.'),
            new ProviderField('login_configuration_id', 'Login configuration ID', required: false, help: 'Only when your Meta app uses Facebook Login for Business.'),
        ];
    }

    /**
     * What the client does in their Meta app. The addresses are shown below
     * the steps.
     *
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open your app on developers.facebook.com, or create one for your business.',
            'Add Facebook Login to the app and enter the sign-in address below as a valid OAuth redirect URI.',
            'Fill in the app details on this page and save them. Think of a verify token yourself; any long word will do.',
            'Add Webhooks to the app, choose Page, enter the webhook address below with the same verify token, and subscribe to the field leadgen.',
            'Switch the app to live. Meta may want to review it first before people outside the app can connect a page.',
            'Connect Meta on this page and choose the Facebook page whose leads you want.',
            'Then fetch the forms under Lead sources, check where their answers go, and switch them on.',
        ];
    }

    /**
     * Meta's sign-in has no use for a verifier.
     */
    public function signInUrl(IntegrationApp $app, string $redirectUri, string $state, #[SensitiveParameter] string $verifier): string
    {
        $configuration = $app->setting('login_configuration_id');

        return 'https://www.facebook.com/'.MetaGraph::VERSION.'/dialog/oauth?'.Arr::query([
            'client_id' => (string) $app->setting('app_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'response_type' => 'code',
            ...($configuration === null
                // Asks again for a permission that was refused before.
                ? ['scope' => implode(',', self::PERMISSIONS), 'auth_type' => 'rerequest']
                // The configuration names the permissions.
                : ['config_id' => $configuration, 'override_default_response_type' => 'true']),
        ]);
    }

    public function exchangeCode(IntegrationApp $app, string $redirectUri, #[SensitiveParameter] string $code, #[SensitiveParameter] string $verifier): Credentials
    {
        $client = [
            'client_id' => (string) $app->setting('app_id'),
            'client_secret' => (string) $app->secrets()->get('app_secret'),
        ];
        $answer = $this->graph->signIn('oauth/access_token', [...$client, 'redirect_uri' => $redirectUri, 'code' => $code]);

        // A token of a system user has no end and cannot be exchanged.
        if ($answer->json('expires_in') !== null) {
            $answer = $this->graph->signIn('oauth/access_token', [
                ...$client,
                'grant_type' => 'fb_exchange_token',
                'fb_exchange_token' => $this->text($answer->json('access_token')),
            ]);
        }

        $token = $this->text($answer->json('access_token'));
        $missing = $this->graph->inspect($app, $token, userIsWaiting: true)->missing(self::NEEDED_PERMISSIONS);

        if ($missing !== []) {
            throw new OAuthRefused(__('Meta did not give these permissions: :permissions. Connect again and allow them.', ['permissions' => implode(', ', $missing)]));
        }

        return new Credentials(['user_token' => $token]);
    }

    public function accounts(IntegrationApp $app, #[SensitiveParameter] Credentials $grant): array
    {
        $accounts = [];
        $after = null;

        for ($request = 0; $request < self::MAX_ACCOUNT_REQUESTS; $request++) {
            $answer = $this->graph->withToken($app, $this->userToken($grant), 'GET', 'me/accounts', array_filter([
                'fields' => 'id,name',
                'limit' => '100',
                'after' => $after,
            ], is_string(...)), userIsWaiting: true);
            $pages = $answer->json('data');

            foreach (is_array($pages) ? $pages : [] as $page) {
                if (is_array($page) && is_string($page['id'] ?? null)) {
                    $accounts[$page['id']] = new ProviderAccount($page['id'], is_string($page['name'] ?? null) ? $page['name'] : $page['id']);
                }
            }

            $after = $answer->json('paging.cursors.after');

            if ($answer->json('paging.next') === null || ! is_string($after)) {
                break;
            }
        }

        usort($accounts, fn (ProviderAccount $a, ProviderAccount $b): int => strnatcasecmp($a->name, $b->name));

        return $accounts;
    }

    public function connect(IntegrationApp $app, #[SensitiveParameter] Credentials $grant, string $accountId): ConnectedAccount
    {
        if (! ctype_digit($accountId)) {
            throw new OAuthRefused(__('Choose a page from the list.'));
        }

        $page = $this->graph->withToken($app, $this->userToken($grant), 'GET', $accountId, ['fields' => 'id,name,access_token'], userIsWaiting: true);
        $token = $page->json('access_token');

        if ($page->json('id') !== $accountId || ! is_string($token) || $token === '') {
            throw new OAuthRefused(__('You have no role on this page that allows connecting it.'));
        }

        $this->subscribe($app, $token, $accountId);
        $name = $page->json('name');

        return new ConnectedAccount(
            new ProviderAccount($accountId, is_string($name) && $name !== '' ? $name : $accountId),
            new Credentials(['page_token' => $token]),
            $this->graph->inspect($app, $token, userIsWaiting: true)->expiresAt,
        );
    }

    /**
     * As the app, so it also works when the page's token no longer does.
     */
    public function disconnect(IntegrationApp $app, IntegrationConnection $connection): void
    {
        if ($connection->external_account_id !== null) {
            $this->graph->asApp($app, 'DELETE', "{$connection->external_account_id}/subscribed_apps", connection: $connection, userIsWaiting: true);
        }
    }

    /**
     * Asks the page to send its leads. What it sends to the app already is
     * named again, because Meta replaces the whole list.
     */
    private function subscribe(IntegrationApp $app, #[SensitiveParameter] string $pageToken, string $pageId): void
    {
        $fields = array_unique([...$this->graph->subscribedFields($app, $pageToken, $pageId, userIsWaiting: true), self::LEADS]);
        $answer = $this->graph->withToken($app, $pageToken, 'POST', "{$pageId}/subscribed_apps", ['subscribed_fields' => implode(',', $fields)], userIsWaiting: true);

        if (! filter_var($answer->json('success'), FILTER_VALIDATE_BOOLEAN)) {
            throw new OAuthRefused(__('Meta did not accept the subscription to the leads of this page.'));
        }
    }

    private function userToken(#[SensitiveParameter] Credentials $grant): string
    {
        return $this->text($grant->get('user_token'));
    }

    /**
     * @throws OAuthRefused
     */
    private function text(#[SensitiveParameter] mixed $token): string
    {
        return is_string($token) && $token !== '' ? $token : throw new OAuthRefused(__('Meta sent no token. Connect again.'));
    }
}
