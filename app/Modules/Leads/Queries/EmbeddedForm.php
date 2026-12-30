<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Contracts\CaptchaVerifier;
use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Models\CustomField;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;

/**
 * What the embed script needs to draw a form (DES-0007 "Lead capture", #2).
 * It is public, so it holds the fields to show and nothing about where they
 * go. Attribution fields are not shown: the script fills those in itself.
 */
class EmbeddedForm
{
    /** What a visitor agrees to unless the form has a text of its own. */
    private const string CONSENT_TEXT = 'Send me offers and news by email. I can unsubscribe at any time.';

    private const string SMS_CONSENT_TEXT = 'Send me offers and news by SMS. I can opt out at any time.';

    /** The label, input and `autocomplete` value of the fixed targets. */
    private const array FIXED = [
        'contact.first_name' => ['First name', 'text', 'given-name'],
        'contact.last_name' => ['Last name', 'text', 'family-name'],
        'contact.email' => ['Email', 'email', 'email'],
        'contact.phone' => ['Phone', 'tel', 'tel'],
        'contact.address_line1' => ['Address', 'text', 'address-line1'],
        'contact.address_line2' => ['Address, second line', 'text', 'address-line2'],
        'contact.locality' => ['Town or suburb', 'text', 'address-level2'],
        'contact.region' => ['State or region', 'text', 'address-level1'],
        'contact.postcode' => ['Postcode', 'text', 'postal-code'],
        'contact.country_code' => ['Country code', 'text', 'country'],
        FieldTargets::MARKETING_CONSENT => [self::CONSENT_TEXT, 'checkbox', 'off'],
        FieldTargets::SMS_CONSENT => [self::SMS_CONSENT_TEXT, 'checkbox', 'off'],
        FieldTargets::DEAL_TITLE => ['Subject', 'text', 'off'],
        FieldTargets::MESSAGE => ['Message', 'textarea', 'off'],
        'attribution.postcode' => ['Postcode', 'text', 'postal-code'],
        'attribution.locality' => ['Town or suburb', 'text', 'address-level2'],
    ];

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly Container $container,
        private readonly FormFinder $formFinder,
    ) {}

    /**
     * @return array{key: string, url: string, honeypot: string, successUrl: string|null, texts: array{submit: string, sending: string, error: string, choose: string}, captcha: array{provider: string, siteKey: string}|null, unfinished: array{url: string, consent: string, draftField: string, consentField: string}|null, finder: array<string, mixed>|null, fields: list<array{name: string, label: string, input: string, autocomplete: string, required: bool, options: list<array{value: string, label: string}>}>}
     */
    public function handle(LeadSource $source): array
    {
        $options = FormOptions::of($source);

        return [
            'key' => (string) $source->public_key,
            'url' => route('leads.capture.store', ['publicKey' => $source->public_key]),
            'honeypot' => $options->honeypot,
            'successUrl' => $options->successUrl,
            'texts' => [
                'submit' => $options->submitLabel ?? __('Send'),
                'sending' => __('Sending…'),
                'error' => __('The form could not be sent. Please try again.'),
                'choose' => __('Choose…'),
            ],
            'captcha' => $options->requiresCaptcha ? $this->captcha() : null,
            'unfinished' => $options->keepsUnfinished ? [
                'url' => route('leads.capture.unfinished', ['publicKey' => $source->public_key]),
                'consent' => $options->consentText,
                'draftField' => FormOptions::DRAFT_FIELD,
                'consentField' => FormOptions::CONSENT_FIELD,
            ] : null,
            'finder' => $this->formFinder->embedded($source, $options),
            'fields' => $this->fields($source, $options),
        ];
    }

    /**
     * The HTML a website includes to show the form.
     */
    public function snippet(LeadSource $source): string
    {
        return '<div data-crm-form="'.e((string) $source->public_key).'"></div>'."\n"
            .'<script src="'.e(route('leads.capture.embed', ['publicKey' => $source->public_key])).'" async></script>';
    }

    /**
     * The widget of the connected provider; null while there is none, and the
     * form then works without a captcha (`CheckCaptcha`).
     *
     * @return array{provider: string, siteKey: string}|null
     */
    public function captcha(): ?array
    {
        foreach ($this->container->tagged(CaptchaVerifier::class) as $verifier) {
            if ($verifier instanceof CaptchaVerifier && ($siteKey = $verifier->siteKey()) !== null) {
                return ['provider' => $verifier->key(), 'siteKey' => $siteKey];
            }
        }

        return null;
    }

    /**
     * In the order the administrator gave them; a mapped field without an
     * entry in the list comes last.
     *
     * @return list<array{name: string, label: string, input: string, autocomplete: string, required: bool, options: list<array{value: string, label: string}>}>
     */
    private function fields(LeadSource $source, FormOptions $options): array
    {
        $fieldMap = $source->field_map ?? [];
        $customFields = $this->customFields->definitions(Deal::ALIAS)->keyBy('key');
        $fields = [];

        foreach (array_unique([...array_keys($options->fields), ...array_keys($fieldMap)]) as $name) {
            $shape = isset($fieldMap[$name]) ? $this->shape($fieldMap[$name], $customFields) : null;

            if ($shape === null) {
                continue;
            }

            $fields[] = [
                'name' => (string) $name,
                'label' => $options->fields[$name]['label'] ?? $shape['label'],
                'input' => $shape['input'],
                'autocomplete' => $shape['autocomplete'],
                'required' => $options->fields[$name]['required'] ?? false,
                'options' => $shape['options'],
            ];
        }

        return $fields;
    }

    /**
     * Null for a target visitors do not fill in, and for a custom field that
     * is archived or gone.
     *
     * @param  Collection<string, CustomField>  $customFields
     * @return array{label: string, input: string, autocomplete: string, options: list<array{value: string, label: string}>}|null
     */
    private function shape(string $target, Collection $customFields): ?array
    {
        if (isset(self::FIXED[$target])) {
            [$label, $input, $autocomplete] = self::FIXED[$target];

            return ['label' => __($label), 'input' => $input, 'autocomplete' => $autocomplete, 'options' => []];
        }

        $field = $customFields->get((string) FieldTargets::customFieldKey($target));

        if ($field === null || $field->isArchived()) {
            return null;
        }

        return [
            'label' => $field->label,
            'input' => $field->fieldType()->input(),
            'autocomplete' => 'off',
            'options' => array_map(
                fn (string $value): array => ['value' => $value, 'label' => $field->optionLabel($value) ?? $value],
                $field->fieldType()->usesOptions() ? $field->optionValues() : [],
            ),
        ];
    }
}
