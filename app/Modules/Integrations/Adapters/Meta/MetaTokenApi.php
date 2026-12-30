<?php

namespace App\Modules\Integrations\Adapters\Meta;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Calls to Meta's Graph API with the token an administrator entered on a
 * connection (WhatsApp, conversion events), unlike `MetaGraph`, whose tokens
 * come from a sign-in.
 *
 * The token goes in a header, never in the address. With the app secret on
 * the connection, each call also proves that it comes from the app's server.
 */
class MetaTokenApi
{
    public const string BASE_URL = 'https://graph.facebook.com/'.MetaGraph::VERSION;

    /**
     * The token has expired, was withdrawn or never was one.
     */
    private const string INVALID_TOKEN = '190';

    public function __construct(
        private readonly CallProvider $callProvider,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    /**
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function get(IntegrationConnection $connection, string $path, array $parameters = [], bool $userIsWaiting = false): Response
    {
        return $this->send($connection, $userIsWaiting, fn (PendingRequest $http, array $proof): Response => $http->get($path, [...$parameters, ...$proof]));
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @throws IntegrationRequestFailed
     */
    public function post(IntegrationConnection $connection, string $path, array $body): Response
    {
        return $this->send($connection, false, fn (PendingRequest $http, array $proof): Response => $http->asJson()->withQueryParameters($proof)->post($path, $body));
    }

    /**
     * @param  callable(PendingRequest, array<string, string>): Response  $call
     *
     * @throws IntegrationRequestFailed
     */
    private function send(IntegrationConnection $connection, bool $userIsWaiting, callable $call): Response
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        $token = (string) $connection->secrets()->get('access_token');
        $secret = $connection->secrets()->get('app_secret');
        $proof = $secret === null || $secret === '' ? [] : ['appsecret_proof' => hash_hmac('sha256', $token, $secret)];

        try {
            return $this->callProvider->handle(
                $connection,
                self::BASE_URL,
                fn (PendingRequest $http): Response => $call($http->withToken($token), $proof),
                $userIsWaiting,
                fn (Response $response): mixed => $response->json('error.code'),
            );
        } catch (IntegrationRequestFailed $exception) {
            if ($connection->exists && $exception->errorCode === self::INVALID_TOKEN) {
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($exception->getMessage(), revoked: true), $startedAt);
            }

            throw $exception;
        }
    }
}
