<?php

namespace App\Modules\Integrations\Adapters\Captcha;

/**
 * Cloudflare Turnstile, for the forms of Leads (#7).
 */
class TurnstileCaptcha extends SiteVerifyCaptcha
{
    public const string KEY = 'turnstile';

    public function key(): string
    {
        return self::KEY;
    }

    public function tokenField(): string
    {
        return 'cf-turnstile-response';
    }

    protected function baseUrl(): string
    {
        return 'https://challenges.cloudflare.com';
    }

    protected function path(): string
    {
        return 'turnstile/v0/siteverify';
    }
}
