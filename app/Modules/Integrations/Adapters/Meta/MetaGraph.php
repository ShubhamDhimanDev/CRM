<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/**
 * Calls to Meta's Graph API with the client's own Meta app (DES-0004).
 *
 * Tokens go in a header, never in the address. Every call with a user's or
 * page's token also proves that it comes from the app's own server
 * (`appsecret_proof`), so apps that require the proof work too.
 */
class MetaGraph
{
    /**
     * The provider key.
     */
    public const string KEY = 'meta';

    /**
     * Meta supports a version for about two years.
     */
    public const string VERSION = 'v27.0';

    private const string BASE_URL = 'https://graph.facebook.com/'.self::VERSION;

    /**
     * The token has expired, was withdrawn or never was one.
     */
    private const string INVALID_TOKEN = '190';

    public function __construct(
        private readonly CallProvider $callProvider,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    /**
     * A call without a token, for the sign-in itself.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function signIn(string $path, #[SensitiveParameter] array $parameters): Response
    {
        return $this->send('GET', $path, $parameters, null, null, userIsWaiting: true);
    }

    /**
     * A call as the app itself.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function asApp(IntegrationApp $app, string $method, string $path, #[SensitiveParameter] array $parameters = [], ?IntegrationConnection $connection = null, bool $userIsWaiting = false): Response
    {
        return $this->send($method, $path, $parameters, $app->setting('app_id').'|'.$this->secret($app), $connection, $userIsWaiting);
    }

    /**
     * A call with a user's or page's token. When the token belongs to the
     * connection and Meta no longer accepts it, the connection is `revoked`,
     * which alerts its managers.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function withToken(IntegrationApp $app, #[SensitiveParameter] string $token, string $method, string $path, array $parameters = [], ?IntegrationConnection $connection = null, bool $userIsWaiting = false): Response
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        $parameters['appsecret_proof'] = hash_hmac('sha256', $token, $this->secret($app));

        try {
            return $this->send($method, $path, $parameters, $token, $connection, $userIsWaiting);
        } catch (IntegrationRequestFailed $exception) {
            if ($connection !== null && $exception->errorCode === self::INVALID_TOKEN) {
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($exception->getMessage(), revoked: true), $startedAt);
            }

            throw $exception;
        }
    }

    /**
     * What Meta knows about a token.
     *
     * @throws IntegrationRequestFailed
     */
    public function inspect(IntegrationApp $app, #[SensitiveParameter] string $token, ?IntegrationConnection $connection = null, bool $userIsWaiting = false): MetaToken
    {
        return MetaToken::fromAnswer($this->asApp($app, 'GET', 'debug_token', ['input_token' => $token], $connection, $userIsWaiting)->json('data'));
    }

    /**
     * What the page sends to the app, for example `leadgen`.
     *
     * @return list<string>
     *
     * @throws IntegrationRequestFailed
     */
    public function subscribedFields(IntegrationApp $app, #[SensitiveParameter] string $pageToken, string $pageId, ?IntegrationConnection $connection = null, bool $userIsWaiting = false): array
    {
        $apps = $this->withToken($app, $pageToken, 'GET', "{$pageId}/subscribed_apps", [], $connection, $userIsWaiting)->json('data');

        foreach (is_array($apps) ? $apps : [] as $subscribed) {
            if (is_array($subscribed) && ($subscribed['id'] ?? null) === $app->setting('app_id')) {
                $fields = $subscribed['subscribed_fields'] ?? [];

                return is_array($fields) ? array_values(array_filter($fields, is_string(...))) : [];
            }
        }

        return [];
    }

    /**
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    private function send(string $method, string $path, #[SensitiveParameter] array $parameters, #[SensitiveParameter] ?string $token, ?IntegrationConnection $connection, bool $userIsWaiting): Response
    {
        return $this->callProvider->handle(
            $connection ?? new IntegrationConnection(['provider' => self::KEY]),
            self::BASE_URL,
            function (PendingRequest $http) use ($method, $path, $parameters, $token): Response {
                if ($token !== null) {
                    $http->withToken($token);
                }

                return match ($method) {
                    'POST' => $http->asForm()->post($path, $parameters),
                    'DELETE' => $http->asForm()->delete($path, $parameters),
                    default => $http->get($path, $parameters),
                };
            },
            $userIsWaiting,
            fn (Response $response): mixed => $response->json('error.code'),
        );
    }

    private function secret(IntegrationApp $app): string
    {
        return (string) $app->secrets()->get('app_secret');
    }
}
