<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Contracts\CaptchaVerifier;
use App\Modules\Leads\Enums\CaptchaVerdict;
use App\Modules\Leads\Enums\RejectionReason;
use App\Modules\Leads\Models\LeadSource;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Checks the captcha of a form post with the connected provider (#7).
 *
 * A lead is never lost to the install's own trouble: while no provider is
 * connected, or the provider cannot answer, the post is accepted and a
 * warning logged. The honeypot and the rate limits still protect the form.
 */
class CheckCaptcha
{
    /**
     * Longer than the token of any provider.
     */
    private const int TOKEN_MAX = 8192;

    public function __construct(private readonly Container $container) {}

    /**
     * @param  array<string, mixed>  $fields
     * @return RejectionReason|null Null when the post may go on
     */
    public function handle(LeadSource $source, array $fields, ?string $ip): ?RejectionReason
    {
        $available = array_filter($this->verifiers(), fn (CaptchaVerifier $verifier): bool => $verifier->isAvailable());

        if ($available === []) {
            $this->warn($source, 'no captcha provider is connected');

            return null;
        }

        foreach ($available as $verifier) {
            $token = $fields[$verifier->tokenField()] ?? null;

            if (! is_string($token)) {
                continue;
            }

            $verdict = strlen($token) > self::TOKEN_MAX ? CaptchaVerdict::Failed : $verifier->verify($token, $ip);

            if ($verdict === CaptchaVerdict::Unknown) {
                $this->warn($source, "the captcha provider [{$verifier->key()}] could not answer");
            }

            return $verdict === CaptchaVerdict::Failed ? RejectionReason::CaptchaFailed : null;
        }

        return RejectionReason::CaptchaMissing;
    }

    /**
     * The fields without the tokens of any provider, connected or not.
     *
     * @param  array<string, string|int|float|bool|list<string|int|float|bool>>  $fields
     * @return array<string, string|int|float|bool|list<string|int|float|bool>>
     */
    public function withoutTokens(array $fields): array
    {
        return array_diff_key($fields, array_flip(array_map(fn (CaptchaVerifier $verifier): string => $verifier->tokenField(), $this->verifiers())));
    }

    /**
     * @return list<CaptchaVerifier>
     */
    private function verifiers(): array
    {
        $verifiers = [];

        foreach ($this->container->tagged(CaptchaVerifier::class) as $verifier) {
            if ($verifier instanceof CaptchaVerifier) {
                $verifiers[] = $verifier;
            }
        }

        return $verifiers;
    }

    /**
     * One line per form and minute.
     */
    private function warn(LeadSource $source, string $reason): void
    {
        RateLimiter::attempt("leads:captcha-skipped:{$source->id}", 1, function () use ($source, $reason): void {
            Log::warning('Form posts are accepted without a captcha check.', ['source' => $source->key, 'reason' => $reason]);
        });
    }
}
