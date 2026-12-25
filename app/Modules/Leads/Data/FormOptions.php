<?php

namespace App\Modules\Leads\Data;

use App\Modules\Leads\Models\LeadSource;

/**
 * The capture options of a form source (`lead_sources.options`, DES-0007
 * "Leads"), read safely: a value of the wrong kind counts as not set.
 */
final readonly class FormOptions
{
    /**
     * The hidden field people leave empty, unless the form names its own.
     */
    public const string DEFAULT_HONEYPOT = 'crm_website_url';

    /**
     * @param  list<string>  $allowedOrigins  Such as `https://www.example.com`; empty allows every website
     * @param  string|null  $successUrl  The page to go to afterwards
     * @param  array<string, array{label: string|null, required: bool}>  $fields  How the embedded form shows its fields, by name and in order
     */
    private function __construct(
        public bool $requiresCaptcha,
        public string $honeypot,
        public array $allowedOrigins,
        public ?string $successUrl,
        public ?string $submitLabel,
        public array $fields,
    ) {}

    public static function of(LeadSource $source): self
    {
        $options = $source->options ?? [];
        $honeypot = $options['honeypot'] ?? null;
        $origins = $options['allowed_origins'] ?? null;
        $successUrl = $options['success_url'] ?? null;
        $submitLabel = $options['submit_label'] ?? null;
        $fields = $options['fields'] ?? null;

        return new self(
            requiresCaptcha: ($options['captcha'] ?? false) === true,
            honeypot: is_string($honeypot) && trim($honeypot) !== '' ? trim($honeypot) : self::DEFAULT_HONEYPOT,
            allowedOrigins: array_map(self::normalizeOrigin(...), array_values(array_filter(is_array($origins) ? $origins : [], is_string(...)))),
            successUrl: is_string($successUrl) && preg_match('#^https?://#i', $successUrl) === 1 ? $successUrl : null,
            submitLabel: is_string($submitLabel) && $submitLabel !== '' ? $submitLabel : null,
            fields: self::fields(is_array($fields) ? $fields : []),
        );
    }

    /**
     * Whether a post with this `Origin` header may use the form. Browsers
     * send the header with every post from another website.
     */
    public function allowsOrigin(?string $origin): bool
    {
        return $this->allowedOrigins === []
            || ($origin !== null && in_array(self::normalizeOrigin($origin), $this->allowedOrigins, true));
    }

    /**
     * @param  array<array-key, mixed>  $fields
     * @return array<string, array{label: string|null, required: bool}>
     */
    private static function fields(array $fields): array
    {
        $shown = [];

        foreach ($fields as $field) {
            if (is_array($field) && is_string($field['name'] ?? null)) {
                $label = $field['label'] ?? null;
                $shown[$field['name']] = [
                    'label' => is_string($label) && $label !== '' ? $label : null,
                    'required' => ($field['required'] ?? false) === true,
                ];
            }
        }

        return $shown;
    }

    private static function normalizeOrigin(string $origin): string
    {
        return rtrim(strtolower(trim($origin)), '/');
    }
}
