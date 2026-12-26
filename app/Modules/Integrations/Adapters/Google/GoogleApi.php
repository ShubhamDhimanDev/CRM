<?php

namespace App\Modules\Integrations\Adapters\Google;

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
 * Calls to Google with the client's own Google app (DES-0004, DES-0012).
 *
 * An access token works for an hour. It is renewed with the refresh token
 * shortly before, one at a time per connection, and once more when Google
 * refuses it early. When Google refuses the refresh token itself, the user
 * has to sign in again: the connection is `revoked`.
 */
class GoogleApi
{
    /**
     * The provider key.
     */
    public const string KEY = 'google_workspace';

    public const string LABEL = 'Google Workspace';

    /**
     * Google's error for a refresh token that no longer works.
     */
    public const string INVALID_GRANT = 'invalid_grant';

    /**
     * Google's reasons for a refusal that only asks to slow down. They come
     * with HTTP 403 too.
     */
    private const array RATE_LIMITS = ['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded', 'dailyLimitExceeded'];

    private const string GMAIL = 'https://gmail.googleapis.com';

    private const string ACCOUNTS = 'https://oauth2.googleapis.com';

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
     * A call to Gmail for a connected mailbox.
     *
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws IntegrationRequestFailed
     */
    public function gmail(IntegrationConnection $connection, Closure $send, bool $userIsWaiting = false): Response
    {
        $startedAt = CarbonImmutable::now()->startOfSecond();
        $token = $this->accessToken($connection, $userIsWaiting);

        try {
            return $this->gmailWith($token, $send, $userIsWaiting, $connection);
        } catch (IntegrationRequestFailed $exception) {
            if (! $exception->isUnauthorized()) {
                throw $exception;
            }
        }

        try {
            return $this->gmailWith($this->accessToken($connection, $userIsWaiting, refused: $token), $send, $userIsWaiting, $connection);
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->isUnauthorized()) {
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed($exception->getMessage()), $startedAt);
            }

            throw $exception;
        }
    }

    /**
     * A call to Gmail with a token that may not be stored yet.
     *
     * @param  Closure(PendingRequest): Response  $send
     *
     * @throws IntegrationRequestFailed
     */
    public function gmailWith(#[SensitiveParameter] string $token, Closure $send, bool $userIsWaiting = false, ?IntegrationConnection $connection = null): Response
    {
        return $this->callProvider->handle(
            $this->unsaved($connection),
            self::GMAIL,
            fn (PendingRequest $http): Response => $send($http->withToken($token)),
            $userIsWaiting,
            $this->reason(...),
        );
    }

    /**
     * Asks Google for tokens.
     *
     * @param  array<string, string>  $parameters
     *
     * @throws IntegrationRequestFailed
     */
    public function tokens(IntegrationApp $app, #[SensitiveParameter] array $parameters, bool $userIsWaiting = false, ?IntegrationConnection $connection = null): Response
    {
        return $this->callProvider->handle(
            $this->unsaved($connection),
            self::ACCOUNTS,
            fn (PendingRequest $http): Response => $http->asForm()->post('token', [
                'client_id' => (string) $app->setting('client_id'),
                'client_secret' => (string) $app->secrets()->get('client_secret'),
                ...$parameters,
            ]),
            $userIsWaiting,
            $this->reason(...),
        );
    }

    /**
     * Takes the user's permission back at Google.
     *
     * @throws IntegrationRequestFailed
     */
    public function revoke(#[SensitiveParameter] string $token, IntegrationConnection $connection): void
    {
        $this->callProvider->handle(
            $this->unsaved($connection),
            self::ACCOUNTS,
            fn (PendingRequest $http): Response => $http->asForm()->post('revoke', ['token' => $token]),
            userIsWaiting: true,
            errorCode: $this->reason(...),
        );
    }

    /**
     * Whether the same call may work after a while.
     */
    public static function isTemporary(IntegrationRequestFailed $exception): bool
    {
        return $exception->isOutage() || self::isRateLimit($exception);
    }

    public static function isRateLimit(IntegrationRequestFailed $exception): bool
    {
        return $exception->status === 429 || in_array($exception->errorCode, self::RATE_LIMITS, true);
    }

    /**
     * @param  string|null  $refused  A token Google no longer accepts although its hour is not over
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
            return Cache::lock("integrations:google-token:{$connection->id}", self::LOCK_SECONDS)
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
                $this->recordConnectionResult->handle($connection, ConnectionCheckResult::failed(__('Google no longer accepts the sign-in.'), revoked: true), $startedAt);
            }

            throw $exception;
        }

        $token = $answer->json('access_token');

        if (! is_string($token) || $token === '') {
            throw IntegrationRequestFailed::unreachable(self::KEY, self::LABEL);
        }

        $this->store($connection, new Credentials(['access_token' => $token]), $startedAt->addSeconds((int) $answer->json('expires_in', 3600)));

        return $token;
    }

    /**
     * Not when the connection was closed or renewed while Google answered:
     * its keys must not come back.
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

    private function reason(Response $response): ?string
    {
        $error = $response->json('error');
        $reason = is_array($error) ? ($error['errors'][0]['reason'] ?? $error['status'] ?? null) : $error;

        return is_string($reason) ? $reason : null;
    }
}
