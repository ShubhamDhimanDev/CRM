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
     * The fields the embedded form adds for a visitor who agreed that an
     * unfinished form is kept (DES-0021 "Unfinished forms").
     */
    public const string DRAFT_FIELD = 'crm_draft';

    public const string CONSENT_FIELD = 'crm_consent';

    /**
     * What the product finder of the embedded form adds (DES-0032): the ids of
     * the chosen products, the chosen details (`crm_search.<key>`) and the
     * words searched for.
     */
    public const string PRODUCTS_FIELD = 'crm_products';

    public const string SEARCH_FIELD = 'crm_search';

    public const string WORDS_FIELD = 'crm_words';

    /**
     * What the visitor agrees to, unless the form has its own text.
     */
    public const string DEFAULT_CONSENT_TEXT = 'If I do not finish this form, you may keep what I typed and contact me about it.';

    /**
     * @param  list<string>  $allowedOrigins  Such as `https://www.example.com`; empty allows every website
     * @param  string|null  $successUrl  The page to go to afterwards
     * @param  bool  $keepsUnfinished  Whether visitors are asked if an unfinished form may be kept; never with a captcha, whose answer works only once
     * @param  array<string, array{label: string|null, required: bool}>  $fields  How the embedded form shows its fields, by name and in order
     * @param  bool  $hasFinder  Whether visitors can look for products above the form
     * @param  list<string>  $finderFields  Keys of the catalogue's custom fields they choose by
     * @param  bool  $finderShowsPrices  Whether they see the sell prices
     */
    private function __construct(
        public bool $requiresCaptcha,
        public string $honeypot,
        public array $allowedOrigins,
        public ?string $successUrl,
        public ?string $submitLabel,
        public bool $keepsUnfinished,
        public string $consentText,
        public array $fields,
        public bool $hasFinder,
        public array $finderFields,
        public bool $finderShowsPrices,
    ) {}

    public static function of(LeadSource $source): self
    {
        $options = $source->options ?? [];
        $honeypot = $options['honeypot'] ?? null;
        $origins = $options['allowed_origins'] ?? null;
        $successUrl = $options['success_url'] ?? null;
        $submitLabel = $options['submit_label'] ?? null;
        $consentText = $options['consent_text'] ?? null;
        $fields = $options['fields'] ?? null;
        $finder = $options['finder'] ?? null;
        $finderFields = is_array($finder) ? $finder['fields'] ?? null : null;

        return new self(
            requiresCaptcha: ($options['captcha'] ?? false) === true,
            honeypot: is_string($honeypot) && trim($honeypot) !== '' ? trim($honeypot) : self::DEFAULT_HONEYPOT,
            allowedOrigins: array_map(self::normalizeOrigin(...), array_values(array_filter(is_array($origins) ? $origins : [], is_string(...)))),
            successUrl: is_string($successUrl) && preg_match('#^https?://#i', $successUrl) === 1 ? $successUrl : null,
            submitLabel: is_string($submitLabel) && $submitLabel !== '' ? $submitLabel : null,
            keepsUnfinished: ($options['keep_unfinished'] ?? false) === true && ($options['captcha'] ?? false) !== true,
            consentText: is_string($consentText) && $consentText !== '' ? $consentText : __(self::DEFAULT_CONSENT_TEXT),
            fields: self::fields(is_array($fields) ? $fields : []),
            hasFinder: is_array($finder),
            finderFields: array_values(array_filter(is_array($finderFields) ? $finderFields : [], is_string(...))),
            finderShowsPrices: is_array($finder) && ($finder['prices'] ?? false) === true,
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
