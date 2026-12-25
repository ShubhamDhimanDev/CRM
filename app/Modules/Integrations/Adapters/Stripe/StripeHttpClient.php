<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Models\IntegrationConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;
use Stripe\Util\Util;

/**
 * Sends the requests of Stripe's package through `CallProvider`, so they get
 * the timeouts, log lines and safe errors of every other provider.
 *
 * Only the headers Stripe needs are sent; its package also describes the
 * server, which is nobody's business.
 */
class StripeHttpClient implements ClientInterface
{
    private const array HEADERS = ['authorization', 'stripe-version', 'idempotency-key', 'content-type'];

    public function __construct(
        private readonly CallProvider $callProvider,
        private readonly IntegrationConnection $connection,
        private readonly bool $userIsWaiting,
    ) {}

    /**
     * @param  'delete'|'get'|'post'  $method
     * @param  string  $absUrl
     * @param  array<array-key, string>  $headers  Full lines, such as `Stripe-Version: ...`
     * @param  array<string, mixed>  $params
     * @param  bool  $hasFile
     * @param  'v1'|'v2'  $apiMode
     * @param  int|null  $maxNetworkRetries
     * @return array{string, int, CaseInsensitiveArray}
     *
     * @throws IntegrationRequestFailed
     */
    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null): array
    {
        $query = $params === [] ? '' : Util::encodeParameters($params);
        $isRead = $method === 'get';
        $url = $isRead && $query !== '' ? "{$absUrl}?{$query}" : $absUrl;

        $response = $this->callProvider->handle(
            $this->connection,
            StripeApi::BASE_URL,
            function (PendingRequest $http) use ($method, $url, $headers, $query, $isRead): Response {
                $http->withHeaders($this->headers($headers));

                if (! $isRead) {
                    $http->withBody($query, 'application/x-www-form-urlencoded');
                }

                return $http->send(strtoupper($method), $url);
            },
            $this->userIsWaiting,
            fn (Response $response): ?string => $this->errorCode($response),
        );

        return [
            $response->body(),
            $response->status(),
            new CaseInsensitiveArray(array_map(fn (array $values): string => implode(', ', $values), $response->headers())),
        ];
    }

    /**
     * @param  array<array-key, string>  $lines
     * @return array<string, string>
     */
    private function headers(array $lines): array
    {
        $headers = [];

        foreach ($lines as $line) {
            $name = trim(Str::before($line, ':'));

            if (in_array(strtolower($name), self::HEADERS, true)) {
                $headers[$name] = trim(Str::after($line, ':'));
            }
        }

        return $headers;
    }

    private function errorCode(Response $response): ?string
    {
        $code = $response->json('error.code') ?? $response->json('error.type');

        return is_string($code) ? $code : null;
    }
}
