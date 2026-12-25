<?php

namespace App\Modules\Integrations\Actions;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Contracts\ProviderRegistry;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Platform\Enums\ContextKey;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one way adapters call a provider (DES-0004 "Outbound HTTP rules"):
 * timeouts, a log line without secrets, and errors that are safe to log and
 * store.
 *
 * In a job, a failed call is not repeated here; the job tries again later
 * (`Jobs\ProviderJob`). With `userIsWaiting`, for the few calls made while
 * somebody waits for a page, the timeout is shorter and a call that is safe
 * to repeat is tried up to two more times. A POST is, when it carries the
 * provider's `Idempotency-Key`.
 *
 * A provider that refuses the keys (401) puts the connection in `error` at
 * once, which alerts the connection managers. A call made before there is a
 * connection, such as a sign-in, passes one that is not saved.
 *
 * Log lines go to the `integrations` channel: provider, method, path without
 * the query, status, duration and request id; never headers or bodies.
 */
class CallProvider
{
    private const int CONNECT_TIMEOUT = 3;

    private const int TIMEOUT = 10;

    private const int WAITING_TIMEOUT = 5;

    /**
     * Milliseconds before each repeat while a user waits.
     */
    private const array WAITING_RETRIES = [200, 1000];

    /**
     * Methods that can be sent twice without doing the work twice.
     */
    private const array REPEATABLE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'PUT', 'DELETE'];

    /**
     * The longest wait, in seconds, taken over from a provider.
     */
    private const int MAX_RETRY_AFTER = 3600;

    public function __construct(
        private readonly ProviderRegistry $providers,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    /**
     * @param  Closure(PendingRequest): Response  $send  Adds the authentication and sends one request
     * @param  (Closure(Response): (int|string|null))|null  $errorCode  Reads the provider's error code from a refusal
     *
     * @throws IntegrationRequestFailed when there is no answer or its status is 400 or higher
     */
    public function handle(IntegrationConnection $connection, string $baseUrl, Closure $send, bool $userIsWaiting = false, ?Closure $errorCode = null): Response
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        $startedNanoseconds = hrtime(true);
        $sent = null;

        $http = Http::baseUrl($baseUrl)
            ->acceptJson()
            ->withUserAgent('CRM-Integrations/1.0')
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout($userIsWaiting ? self::WAITING_TIMEOUT : self::TIMEOUT)
            ->beforeSending(function (Request $request) use (&$sent): void {
                $sent = $request;
            });

        if ($userIsWaiting) {
            $http->retry(self::WAITING_RETRIES, when: $this->canRepeat(...));
        }

        try {
            $response = $send($http);
        } catch (RequestException $exception) {
            $response = $exception->response;
        } catch (ConnectionException) {
            $response = null;
        }

        /** @var Request|null $sent */
        $this->log($connection, $sent, $response, intdiv(hrtime(true) - $startedNanoseconds, 1_000_000));

        if ($response !== null && ! $response->failed()) {
            return $response;
        }

        $label = $this->providers->get($connection->provider)->label ?? $connection->provider;
        $failure = $response === null
            ? IntegrationRequestFailed::unreachable($connection->provider, $label)
            : IntegrationRequestFailed::answered($connection->provider, $label, $response->status(), $this->retryAfter($response), $this->errorCode($response, $errorCode));

        if ($failure->isUnauthorized() && $connection->exists) {
            $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($failure->getMessage()), $startedAt);
        }

        throw $failure;
    }

    private function canRepeat(Throwable $exception, PendingRequest $request, ?string $method = null): bool
    {
        $headers = $request->getOptions()['headers'] ?? [];
        $hasIdempotencyKey = is_array($headers) && array_key_exists('Idempotency-Key', $headers);

        if (! $hasIdempotencyKey && ! in_array($method, self::REPEATABLE_METHODS, true)) {
            return false;
        }

        if ($exception instanceof RequestException) {
            return $exception->response->status() === 429 || $exception->response->serverError();
        }

        return $exception instanceof ConnectionException;
    }

    /**
     * Only a short code of letters and digits is taken over; anything else
     * could be text about the request.
     *
     * @param  (Closure(Response): (int|string|null))|null  $read
     */
    private function errorCode(Response $response, ?Closure $read): ?string
    {
        $code = $read === null ? null : (string) $read($response);

        return $code !== null && preg_match('/^[A-Za-z0-9_.\/-]{1,50}$/', $code) === 1 ? $code : null;
    }

    /**
     * The provider's `Retry-After`, given in seconds or as a date.
     */
    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        if ($header === '') {
            return null;
        }

        $seconds = ctype_digit($header) ? (int) $header : (int) strtotime($header) - CarbonImmutable::now()->getTimestamp();

        return $seconds < 1 ? null : min($seconds, self::MAX_RETRY_AFTER);
    }

    private function log(IntegrationConnection $connection, ?Request $request, ?Response $response, int $milliseconds): void
    {
        $path = $request === null ? null : parse_url($request->url(), PHP_URL_PATH);
        $failed = $response === null || $response->failed();

        Log::channel('integrations')->log($failed ? 'warning' : 'info', 'Provider request.', [
            'provider' => $connection->provider,
            'connection_id' => $connection->id,
            'method' => $request?->method(),
            'path' => is_string($path) ? $connection->secrets()->redact($path) : null,
            'status' => $response?->status(),
            'duration_ms' => $milliseconds,
            'request_id' => Context::getHidden(ContextKey::RequestId->value),
        ]);
    }
}
