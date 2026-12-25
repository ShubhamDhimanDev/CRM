<?php

namespace App\Modules\Integrations\Adapters\Captcha;

use App\Modules\Integrations\Actions\CallProvider;
use App\Modules\Integrations\Actions\RecordConnectionResult;
use App\Modules\Integrations\Contracts\ConnectionChecker;
use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ConnectionCheckResult;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Leads\Contracts\CaptchaVerifier;
use App\Modules\Leads\Enums\CaptchaVerdict;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * What Turnstile and reCAPTCHA share (DES-0004 "Phase 1 contracts"): both
 * take the secret and the token at a "siteverify" address and answer with
 * `success` and `error-codes`.
 *
 * Refused keys are the install's own mistake: the connection is put in
 * `error`, which alerts its managers, and the visitor is not blamed.
 */
abstract class SiteVerifyCaptcha implements CaptchaVerifier, ConnectionChecker
{
    /**
     * Error codes about the secret, not about the token.
     */
    private const array KEY_ERRORS = ['missing-input-secret', 'invalid-input-secret'];

    /**
     * Error codes for trouble at the provider.
     */
    private const array PROVIDER_ERRORS = ['internal-error'];

    /**
     * A score below this is a bot; only reCAPTCHA v3 gives scores.
     */
    private const float SCORE_MIN = 0.5;

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly CallProvider $callProvider,
        private readonly RecordConnectionResult $recordConnectionResult,
    ) {}

    abstract protected function baseUrl(): string;

    abstract protected function path(): string;

    /**
     * What an administrator enters. The site key is public: the website
     * shows it.
     *
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('site_key', 'Site key', help: 'Shown on the website with the form.'),
            new ProviderField('secret_key', 'Secret key', secret: true, help: 'Used by the CRM to check the answers.'),
        ];
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists($this->key());
    }

    public function siteKey(): ?string
    {
        $siteKey = $this->connections->for($this->key())->settings['site_key'] ?? null;

        return is_string($siteKey) && $siteKey !== '' ? $siteKey : null;
    }

    public function verify(string $token, ?string $ip): CaptchaVerdict
    {
        $connection = $this->connections->for($this->key());

        if ($connection === null) {
            return CaptchaVerdict::Unknown;
        }

        $startedAt = CarbonImmutable::now()->startOfSecond();

        try {
            $answer = $this->ask($connection, $token, $ip);
        } catch (IntegrationRequestFailed $exception) {
            // Any other refusal is about this one token.
            return $exception->isOutage() || $exception->isUnauthorized() ? CaptchaVerdict::Unknown : CaptchaVerdict::Failed;
        }

        if (array_intersect(self::KEY_ERRORS, $answer['errors']) !== []) {
            $this->recordConnectionResult->handle($connection, $this->keysRefused(), $startedAt);

            return CaptchaVerdict::Unknown;
        }

        if (array_intersect(self::PROVIDER_ERRORS, $answer['errors']) !== []) {
            return CaptchaVerdict::Unknown;
        }

        return $answer['success'] && ($answer['score'] === null || $answer['score'] >= self::SCORE_MIN)
            ? CaptchaVerdict::Passed
            : CaptchaVerdict::Failed;
    }

    /**
     * Asks about a made-up token: the provider refuses it, but names the
     * secret when that is wrong.
     */
    public function check(IntegrationConnection $connection): ConnectionCheckResult
    {
        try {
            $answer = $this->ask($connection, 'connection-check', null);
        } catch (IntegrationRequestFailed $exception) {
            return ConnectionCheckResult::failed($exception->getMessage());
        }

        return array_intersect(self::KEY_ERRORS, $answer['errors']) === [] ? ConnectionCheckResult::passed() : $this->keysRefused();
    }

    /**
     * An answer with a verdict counts whatever its HTTP status is.
     *
     * @return array{success: bool, errors: list<string>, score: float|null}
     *
     * @throws IntegrationRequestFailed when there is no answer that can be read
     */
    private function ask(IntegrationConnection $connection, string $token, ?string $ip): array
    {
        $response = null;

        try {
            $this->callProvider->handle($connection, $this->baseUrl(), function (PendingRequest $http) use ($connection, $token, $ip, &$response): Response {
                return $response = $http->asForm()->post($this->path(), array_filter([
                    'secret' => $connection->secrets()->get('secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ], fn (?string $value): bool => $value !== null));
            }, userIsWaiting: true);
        } catch (IntegrationRequestFailed $exception) {
            if (! $response instanceof Response || ! is_bool($response->json('success'))) {
                throw $exception;
            }
        }

        $errors = $response?->json('error-codes');
        $score = $response?->json('score');

        return [
            'success' => $response?->json('success') === true,
            'errors' => is_array($errors) ? array_values(array_filter($errors, is_string(...))) : [],
            'score' => is_numeric($score) ? (float) $score : null,
        ];
    }

    private function keysRefused(): ConnectionCheckResult
    {
        return ConnectionCheckResult::failed(__('The secret key was not accepted.'));
    }
}
