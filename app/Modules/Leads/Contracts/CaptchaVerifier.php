<?php

namespace App\Modules\Leads\Contracts;

use App\Modules\Leads\Enums\CaptchaVerdict;

/**
 * Checks the captcha token of a form post (DES-0004 "Phase 1 contracts",
 * #7). Integrations supplies the adapters and tags them with this contract,
 * so Leads finds them with `app()->tagged(CaptchaVerifier::class)` without
 * knowing Integrations.
 */
interface CaptchaVerifier
{
    /**
     * The provider's key, for example `turnstile`.
     */
    public function key(): string;

    /**
     * Whether it is connected and switched on.
     */
    public function isAvailable(): bool;

    /**
     * The form field the provider's widget puts its token in.
     */
    public function tokenField(): string;

    /**
     * The public key the provider's widget needs on the website; null while
     * the provider is not available.
     */
    public function siteKey(): ?string;

    /**
     * Never throws for a provider in trouble; that is `Unknown`.
     */
    public function verify(string $token, ?string $ip): CaptchaVerdict;
}
