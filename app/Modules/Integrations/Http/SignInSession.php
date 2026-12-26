<?php

namespace App\Modules\Integrations\Http;

use App\Modules\Integrations\Data\Credentials;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * What a sign-in at a provider keeps between its steps, in the session of
 * whoever started it (DES-0004 "OAuth flow"): the `state` and the verifier,
 * for 10 minutes and one use, and then the tokens, encrypted and for 30
 * minutes, until an account is chosen.
 */
class SignInSession
{
    private const int STATE_MINUTES = 10;

    private const int GRANT_MINUTES = 30;

    public function __construct(private readonly Session $session) {}

    /**
     * Starts a sign-in and returns its `state`; an earlier one no longer
     * counts.
     */
    public function start(string $provider): string
    {
        $state = Str::random(40);
        $this->put("state.{$provider}", $state, self::STATE_MINUTES);
        $this->put("verifier.{$provider}", Str::random(64), self::STATE_MINUTES);

        return $state;
    }

    /**
     * The secret of the sign-in that was started last (PKCE); it never leaves
     * the server but for the provider's token address.
     */
    public function verifier(string $provider): string
    {
        return $this->get("verifier.{$provider}") ?? '';
    }

    /**
     * Whether the provider's answer belongs to the sign-in that was started
     * here.
     */
    public function finish(string $provider, mixed $state): bool
    {
        $expected = $this->get("state.{$provider}");
        $this->session->forget($this->key("state.{$provider}"));

        return $expected !== null && is_string($state) && hash_equals($expected, $state);
    }

    public function keep(string $provider, #[SensitiveParameter] Credentials $grant): void
    {
        $this->put("grant.{$provider}", Crypt::encryptString(json_encode($grant->reveal(), JSON_THROW_ON_ERROR)), self::GRANT_MINUTES);
    }

    public function grant(string $provider): ?Credentials
    {
        $encrypted = $this->get("grant.{$provider}");

        if ($encrypted === null) {
            return null;
        }

        try {
            $values = json_decode(Crypt::decryptString($encrypted), associative: true);
        } catch (DecryptException) {
            return null;
        }

        return is_array($values) ? new Credentials($values) : null;
    }

    public function forget(string $provider): void
    {
        $this->session->forget($this->key("grant.{$provider}"));
    }

    private function put(string $name, #[SensitiveParameter] string $value, int $minutes): void
    {
        $this->session->put($this->key($name), ['value' => $value, 'until' => CarbonImmutable::now()->addMinutes($minutes)->getTimestamp()]);
    }

    private function get(string $name): ?string
    {
        $kept = $this->session->get($this->key($name));

        return is_array($kept) && is_string($kept['value'] ?? null) && ($kept['until'] ?? 0) >= CarbonImmutable::now()->getTimestamp()
            ? $kept['value']
            : null;
    }

    private function key(string $name): string
    {
        return "integrations.sign_in.{$name}";
    }
}
