<?php

namespace App\Modules\Integrations\Adapters\Xero;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Data\Credentials;
use App\Modules\Integrations\Models\IntegrationApp;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ProviderApp;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Calls to Xero with the client's own Xero app (DES-0004, DES-0035).
 *
 * An access token works for 30 minutes. Each renewal also brings a new
 * refresh token, which has to be stored; the old one works for another 30
 * minutes, in case the answer got lost. A refresh token ends after 60 days
 * without use, which the hourly check of the connection prevents.
 */
class XeroApi
{
    /**
     * The provider key.
     */
    public const string KEY = 'xero';

    public const string LABEL = 'Xero';

    /**
     * Xero's error for a refresh token that no longer works.
     */
    public const string INVALID_GRANT = 'invalid_grant';

    private const string API = 'https://api.xero.com';

    private const string IDENTITY = 'https://identity.xero.com';

    /**
     * Seconds before its end at which an access token is renewed.
     */
    private const int MARGIN = 120;

    /**
     * Seconds to wait for another process that is renewing the token.
     */
    private const int LOCK_SECONDS = 15;

    public function __construct(
        private readonly CallProvider $callProvider,
        private readonly RecordConnectionResult $recordConnectionResult,
        private readonly ProviderApp $apps,
    ) {}

    /**
     * A call about the connected organisation.
     *
     * @param  Closure(PendingRequest): Response  $send
     * @param  (Closure(Response): void)|null  $onRefusal  Gets the answer of a call that failed
     *
     * @throws IntegrationRequestFailed
     */
    public function call(IntegrationConnection $connection, Closure $send, bool $userIsWaiting = false, ?Closure $onRefusal = null): Response
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        $forOrganisation = fn (PendingRequest $http): Response => $send($http->withHeader('xero-tenant-id', (string) $connection->external_account_id));
        $token = $this->accessToken($connection, $userIsWaiting);

        try {
            return $this->callWith($token, $forOrganisation, $userIsWaiting, $connection, $onRefusal);
        } catch (IntegrationRequestFailed $exception) {
            if (! $exception->isUnauthorized()) {
                $this->noteForbidden($connection, $exception, $startedAt);

                throw $exception;
            }
        }

        try {
            return $this->callWith($this->accessToken($connection, $userIsWaiting, refused: $token), $forOrganisation, $userIsWaiting, $connection, $onRefusal);
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->isUnauthorized()) {
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($exception->getMessage()), $startedAt);
            }

            throw $exception;
        }
    }

    /**
     * A call with a token that may not be stored yet.
     *
     * @param  Closure(PendingRequest): Response  $send
     * @param  (Closure(Response): void)|null  $onRefusal
     *
     * @throws IntegrationRequestFailed
     */
    public function callWith(#[SensitiveParameter] string $token, Closure $send, bool $userIsWaiting = false, ?IntegrationConnection $connection = null, ?Closure $onRefusal = null): Response
    {
        return $this->callProvider->handle(
            $this->unsaved($connection),
            self::API,
            fn (PendingRequest $http): Response => $send($http->withToken($token)),
            $userIsWaiting,
            function (Response $response) use ($onRefusal): ?string {
                if ($onRefusal !== null) {
                    $onRefusal($response);
                }

                return $this->reason($response);
            },
        );
    }

    /**
     * Asks Xero for tokens.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function tokens(IntegrationApp $app, #[SensitiveParameter] array $parameters, bool $userIsWaiting = false, ?IntegrationConnection $connection = null): Response
    {
        return $this->callProvider->handle(
            $this->unsaved($connection),
            self::IDENTITY,
            fn (PendingRequest $http): Response => $http
                ->withBasicAuth((string) $app->setting('client_id'), (string) $app->secrets()->get('client_secret'))
                ->asForm()
                ->post('connect/token', $parameters),
            $userIsWaiting,
            $this->reason(...),
        );
    }

    /**
     * A token for the last call of a connection that is being closed. A
     * renewed one is not stored.
     *
     * @throws IntegrationRequestFailed
     */
    public function lastToken(IntegrationApp $app, IntegrationConnection $connection): ?string
    {
        $token = $this->usable($connection, refused: null);
        $refreshToken = $connection->secrets()->get('refresh_token');

        if ($token !== null || $refreshToken === null) {
            return $token;
        }

        $token = $this->tokens($app, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], userIsWaiting: true, connection: $connection)->json('access_token');

        return is_string($token) ? $token : null;
    }

    /**
     * Xero answers 403 when the organisation was disconnected on its side,
     * so nothing works until somebody connects again.
     */
    private function noteForbidden(IntegrationConnection $connection, IntegrationRequestFailed $exception, CarbonImmutable $startedAt): void
    {
        if ($exception->status === 403) {
            $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($exception->getMessage()), $startedAt);
        }
    }

    /**
     * @param  string|null  $refused  A token Xero no longer accepts although its time is not over
     *
     * @throws IntegrationRequestFailed
     */
    private function accessToken(IntegrationConnection $connection, bool $userIsWaiting, #[SensitiveParameter] ?string $refused = null): string
    {
        $token = $this->usable($connection, $refused);

        if ($token !== null) {
            return $token;
        }

        try {
            return Cache::lock("integrations:xero-token:{$connection->id}", self::LOCK_SECONDS)
                ->block(self::LOCK_SECONDS, function () use ($connection, $userIsWaiting, $refused): string {
                    // Another process may have renewed it meanwhile.
                    $connection->refresh();

                    return $this->usable($connection, $refused) ?? $this->renew($connection, $userIsWaiting);
                });
        } catch (LockTimeoutException) {
            throw IntegrationRequestFailed::unreachable(self::KEY, self::LABEL);
        }
    }

    private function usable(IntegrationConnection $connection, #[SensitiveParameter] ?string $refused): ?string
    {
        $token = $connection->secrets()->get('access_token');
        $isFresh = $connection->token_expires_at?->greaterThan(CarbonImmutable::now()->addSeconds(self::MARGIN)) === true;

        return $isFresh && $token !== $refused ? $token : null;
    }

    /**
     * @throws IntegrationRequestFailed
     */
    private function renew(IntegrationConnection $connection, bool $userIsWaiting): string
    {
        $app = $this->apps->for(self::KEY);
        $refreshToken = $connection->secrets()->get('refresh_token');

        if ($app === null || $refreshToken === null) {
            throw IntegrationRequestFailed::answered(self::KEY, self::LABEL, 401);
        }

        $startedAt = CarbonImmutable::now()->startOfSecond();

        try {
            $answer = $this->tokens($app, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], $userIsWaiting, $connection);
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->errorCode === self::INVALID_GRANT) {
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed(__('Xero no longer accepts the sign-in.'), revoked: true), $startedAt);
            }

            throw $exception;
        }

        $token = $answer->json('access_token');
        $nextRefreshToken = $answer->json('refresh_token');

        if (! is_string($token) || $token === '' || ! is_string($nextRefreshToken) || $nextRefreshToken === '') {
            throw IntegrationRequestFailed::unreachable(self::KEY, self::LABEL);
        }

        $this->store(
            $connection,
            new Credentials(['access_token' => $token, 'refresh_token' => $nextRefreshToken]),
            $startedAt->addSeconds((int) $answer->json('expires_in', 1800)),
        );

        return $token;
    }

    /**
     * Not when the connection was closed or renewed while Xero answered: its
     * keys must not come back.
     */
    private function store(IntegrationConnection $connection, #[SensitiveParameter] Credentials $changes, CarbonImmutable $expiresAt): void
    {
        DB::transaction(function () use ($connection, $changes, $expiresAt): void {
            $stored = IntegrationConnection::query()->lockForUpdate()->find($connection->id);

            if ($stored === null || ! $stored->status->isOpen() || $stored->getRawOriginal('credentials') !== $connection->getRawOriginal('credentials')) {
                return;
            }

            $connection->token_expires_at = $expiresAt;
            $connection->setCredentials($connection->secrets()->merge($changes));
            $connection->save();
        });
    }

    /**
     * For `CallProvider`, which would put a saved connection in `error` on
     * the first refusal, before the token was renewed.
     */
    private function unsaved(?IntegrationConnection $connection): IntegrationConnection
    {
        $unsaved = $connection === null ? new IntegrationConnection(['provider' => self::KEY]) : clone $connection;
        $unsaved->exists = false;

        return $unsaved;
    }

    /**
     * The identity service names an `error`, the API a number.
     */
    private function reason(Response $response): ?string
    {
        $reason = $response->json('error') ?? $response->json('ErrorNumber');

        return is_string($reason) || is_int($reason) ? (string) $reason : null;
    }
}
