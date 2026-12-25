<?php

namespace App\Modules\Integrations\Adapters\Captcha;

/**
 * Google reCAPTCHA (v2 and v3), for the forms of Leads (#7).
 */
class RecaptchaCaptcha extends SiteVerifyCaptcha
{
    public const string KEY = 'recaptcha';

    public function key(): string
    {
        return self::KEY;
    }

    public function tokenField(): string
    {
        return 'g-recaptcha-response';
    }

    protected function baseUrl(): string
    {
        return 'https://www.google.com';
    }

    protected function path(): string
    {
        return 'recaptcha/api/siteverify';
    }
}
