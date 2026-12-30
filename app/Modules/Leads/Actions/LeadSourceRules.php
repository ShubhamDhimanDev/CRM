<?php

namespace App\Modules\Leads\Actions;

use App\Modules\Leads\Data\FieldTargets;
use App\Modules\Leads\Data\FormFieldDefinition;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\FormOptions;
use App\Modules\Leads\Data\LeadSourceData;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\SourceType;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Leads\Queries\FormFinder;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Pipelines\Models\Pipeline;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Models\Tag;
use Illuminate\Validation\ValidationException;

/**
 * Shared rules of lead sources (DES-0007 K18).
 */
class LeadSourceRules
{
    public const int NAME_MAX = 100;

    public const int FIELDS_MAX = 100;

    public const int LABEL_MAX = 150;

    public const int TAGS_MAX = 20;

    public const int ORIGINS_MAX = 50;

    public const int URL_MAX = 2000;

    public const int CONSENT_MAX = 500;

    public const int FINDER_FIELDS_MAX = 4;

    /**
     * One of these must be mapped, or every post would be refused.
     */
    private const array IDENTIFYING_TARGETS = ['contact.first_name', 'contact.last_name', 'contact.email', 'contact.phone'];

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly Settings $settings,
        private readonly FormFinder $formFinder,
    ) {}

    /**
     * An unmapped form or ad platform would create empty leads, and a form
     * that asks for nobody's details none at all.
     *
     * @throws ValidationException keyed `field_map`
     */
    public function ensureCanActivate(LeadSource $source): void
    {
        $fieldMap = $source->field_map ?? [];

        if (in_array($source->type, [SourceType::Form, SourceType::AdPlatform], true) && $fieldMap === []) {
            throw ValidationException::withMessages(['field_map' => __('Map at least one field before switching the source on.')]);
        }

        if (in_array($source->type, [SourceType::Form, SourceType::AdPlatform], true) && array_intersect(self::IDENTIFYING_TARGETS, $fieldMap) === []) {
            throw ValidationException::withMessages(['field_map' => __('Map a name, an email or a phone number before switching the form on.')]);
        }
    }

    /**
     * The manual and import sources are always on.
     *
     * @throws ValidationException keyed `source`
     */
    public function ensureCanStop(LeadSource $source): void
    {
        if ($source->isBuiltIn()) {
            throw ValidationException::withMessages(['source' => __(':source is always on and cannot be switched off or archived.', ['source' => $source->name])]);
        }
    }

    /**
     * @throws ValidationException keyed `name`
     */
    public function name(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['name' => __('Enter a name of at most :max characters.', ['max' => self::NAME_MAX])]);
        }

        return $name;
    }

    /**
     * An active pipeline, the one the source already has, or null for the
     * default.
     *
     * @throws ValidationException keyed `pipeline_id`
     */
    public function pipelineId(?int $pipelineId, ?int $currentId): ?int
    {
        if ($pipelineId !== null && $pipelineId !== $currentId && Pipeline::query()->whereKey($pipelineId)->whereNull('archived_at')->doesntExist()) {
            throw ValidationException::withMessages(['pipeline_id' => __('Choose a pipeline from the list.')]);
        }

        return $pipelineId;
    }

    /**
     * The mapped fields, tidied: every name once, each going to a place that
     * exists. A target the source already uses stays valid when its custom
     * field has been archived since.
     *
     * @param  list<FormFieldDefinition>  $fields
     * @param  array<string, string>  $currentMap
     * @return list<FormFieldDefinition>
     *
     * @throws ValidationException keyed `fields`, `fields.<index>.name`, `fields.<index>.target` or `fields.<index>.label`
     */
    public function fields(array $fields, array $currentMap, string $honeypot): array
    {
        if (count($fields) > self::FIELDS_MAX) {
            throw ValidationException::withMessages(['fields' => __('Map at most :max fields.', ['max' => self::FIELDS_MAX])]);
        }

        $targets = [...FieldTargets::fixed(), ...array_values($currentMap)];

        foreach ($this->customFields->definitions(Deal::ALIAS) as $field) {
            $targets[] = FieldTargets::CUSTOM_FIELD_PREFIX.$field->key;
        }

        $names = [FormFields::comparableName($honeypot) => true];
        $errors = [];
        $tidied = [];

        foreach ($fields as $index => $field) {
            $name = trim($field->name);
            $label = trim($field->label ?? '');
            $comparable = FormFields::comparableName($name);

            if ($comparable === '' || mb_strlen($name) > FormFields::NAME_MAX) {
                $errors["fields.{$index}.name"] = __('Enter the field name of at most :max characters.', ['max' => FormFields::NAME_MAX]);
            } elseif (isset($names[$comparable])) {
                $errors["fields.{$index}.name"] = $comparable === FormFields::comparableName($honeypot)
                    ? __('This name is taken by the hidden field that catches bots.')
                    : __('This field is already in the list.');
            }

            if (! in_array($field->target, $targets, true)) {
                $errors["fields.{$index}.target"] = __('Choose where the field goes from the list.');
            }

            if (mb_strlen($label) > self::LABEL_MAX) {
                $errors["fields.{$index}.label"] = __('Enter a label of at most :max characters.', ['max' => self::LABEL_MAX]);
            }

            $names[$comparable] = true;
            $tidied[] = new FormFieldDefinition($name, $field->target, $label === '' ? null : $label, $field->isRequired);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $tidied;
    }

    /**
     * The `options` of the source: only those that are set, so an option at
     * its default is left out.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException keyed by option
     */
    public function options(LeadSource $source, LeadSourceData $data): array
    {
        $options = [
            'default_tags' => $this->tags($data->defaultTags),
            'default_channel' => $this->channel($data->defaultChannel),
        ];

        if ($source->type === SourceType::Form) {
            $options += [
                'captcha' => $data->requiresCaptcha,
                'honeypot' => $this->honeypot($data->honeypot),
                'allowed_origins' => $this->origins($data->allowedOrigins),
                'success_url' => $this->successUrl($data->successUrl),
                'submit_label' => $this->submitLabel($data->submitLabel),
                'keep_unfinished' => $this->keepsUnfinished($data),
                'consent_text' => $this->consentText($data->consentText),
                'finder' => $this->finder($source, $data),
            ];
        }

        return array_filter($options, fn (mixed $value): bool => ! in_array($value, [null, false, []], true));
    }

    /**
     * Unfinished forms come in without a captcha, so a form that needs one
     * cannot keep them: bots would come in that way.
     *
     * @throws ValidationException keyed `keep_unfinished`
     */
    private function keepsUnfinished(LeadSourceData $data): bool
    {
        if ($data->keepsUnfinished && $data->requiresCaptcha) {
            throw ValidationException::withMessages(['keep_unfinished' => __('Unfinished forms cannot be kept while the form asks for a captcha. Choose one of the two.')]);
        }

        return $data->keepsUnfinished;
    }

    /**
     * The product finder (DES-0032). A field the form already uses stays valid
     * after it was archived, and so does the finder while the catalogue is off.
     *
     * @return array{fields: list<string>, prices: bool}|null
     *
     * @throws ValidationException keyed `finder` or `finder_fields`
     */
    private function finder(LeadSource $source, LeadSourceData $data): ?array
    {
        if (! $data->hasFinder) {
            return null;
        }

        $current = FormOptions::of($source);

        if (! $current->hasFinder && ! $this->formFinder->isAvailable()) {
            throw ValidationException::withMessages(['finder' => __('Switch the catalogue on first: the product finder shows its products.')]);
        }

        $keys = array_values(array_unique($data->finderFields));

        if (count($keys) > self::FINDER_FIELDS_MAX) {
            throw ValidationException::withMessages(['finder_fields' => __('Choose at most :max details.', ['max' => self::FINDER_FIELDS_MAX])]);
        }

        if (array_diff($keys, $current->finderFields, array_column($this->formFinder->fieldOptions(), 'value')) !== []) {
            throw ValidationException::withMessages(['finder_fields' => __('Choose details from the list.')]);
        }

        return ['fields' => $keys, 'prices' => $data->finderShowsPrices];
    }

    /**
     * @throws ValidationException keyed `consent_text`
     */
    private function consentText(?string $text): ?string
    {
        $text = trim((string) $text);

        if (mb_strlen($text) > self::CONSENT_MAX) {
            throw ValidationException::withMessages(['consent_text' => __('Enter a text of at most :max characters.', ['max' => self::CONSENT_MAX])]);
        }

        return $text === '' || $text === FormOptions::DEFAULT_CONSENT_TEXT ? null : $text;
    }

    /**
     * @param  list<string>  $tags
     * @return list<string>
     *
     * @throws ValidationException keyed `default_tags`
     */
    private function tags(array $tags): array
    {
        $unique = [];

        foreach (array_map(Tag::tidy(...), $tags) as $tag) {
            if ($tag !== '') {
                $unique[Tag::normalize($tag)] ??= $tag;
            }
        }

        if (count($unique) > self::TAGS_MAX || array_any($unique, fn (string $tag): bool => mb_strlen($tag) > Tag::MAX_LENGTH)) {
            throw ValidationException::withMessages(['default_tags' => __('Enter at most :count tags of at most :max characters.', ['count' => self::TAGS_MAX, 'max' => Tag::MAX_LENGTH])]);
        }

        return array_values($unique);
    }

    /**
     * @throws ValidationException keyed `default_channel`
     */
    private function channel(?string $channel): ?string
    {
        if ($channel !== null && ! $this->settings->get(LeadChannelsSettings::class)->has($channel)) {
            throw ValidationException::withMessages(['default_channel' => __('Choose a channel from the list.')]);
        }

        return $channel;
    }

    /**
     * @throws ValidationException keyed `honeypot`
     */
    private function honeypot(?string $honeypot): ?string
    {
        $honeypot = trim($honeypot ?? '');

        if ($honeypot === '' || $honeypot === FormOptions::DEFAULT_HONEYPOT) {
            return null;
        }

        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $honeypot) !== 1) {
            throw ValidationException::withMessages(['honeypot' => __('Use letters, digits, hyphens and underscores, starting with a letter.')]);
        }

        return $honeypot;
    }

    /**
     * Websites as browsers name them: scheme, host and an unusual port.
     *
     * @param  list<string>  $origins
     * @return list<string>
     *
     * @throws ValidationException keyed `allowed_origins`
     */
    private function origins(array $origins): array
    {
        $tidied = [];

        foreach ($origins as $origin) {
            $origin = strtolower(trim($origin));

            if ($origin === '') {
                continue;
            }

            if (preg_match('#^(https?)://([a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)(?::(\d{1,5}))?/?$#D', $origin, $parts) !== 1) {
                throw ValidationException::withMessages(['allowed_origins' => __('Enter websites such as https://www.example.com, without a page.')]);
            }

            $port = $parts[3] ?? '';
            $isUsualPort = $port === '' || $port === ($parts[1] === 'https' ? '443' : '80');
            $tidied[] = $parts[1].'://'.$parts[2].($isUsualPort ? '' : ':'.$port);
        }

        $tidied = array_values(array_unique($tidied));

        if (count($tidied) > self::ORIGINS_MAX) {
            throw ValidationException::withMessages(['allowed_origins' => __('Enter at most :max websites.', ['max' => self::ORIGINS_MAX])]);
        }

        return $tidied;
    }

    /**
     * @throws ValidationException keyed `success_url`
     */
    private function successUrl(?string $url): ?string
    {
        $url = trim($url ?? '');

        if ($url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) !== 1 || filter_var($url, FILTER_VALIDATE_URL) === false || strlen($url) > self::URL_MAX) {
            throw ValidationException::withMessages(['success_url' => __('Enter the full address of a page, such as https://www.example.com/thank-you.')]);
        }

        return $url;
    }

    /**
     * @throws ValidationException keyed `submit_label`
     */
    private function submitLabel(?string $label): ?string
    {
        $label = trim($label ?? '');

        if (mb_strlen($label) > self::LABEL_MAX) {
            throw ValidationException::withMessages(['submit_label' => __('Enter a label of at most :max characters.', ['max' => self::LABEL_MAX])]);
        }

        return $label === '' ? null : $label;
    }
}
