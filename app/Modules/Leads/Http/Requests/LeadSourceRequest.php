<?php

namespace App\Modules\Leads\Http\Requests;

use App\Modules\Leads\Actions\LeadSourceRules;
use App\Modules\Leads\Data\FormFieldDefinition;
use App\Modules\Leads\Data\FormFields;
use App\Modules\Leads\Data\LeadSourceData;
use App\Modules\Leads\Http\Requests\Concerns\ReadsTextLists;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The lead source form. `LeadSourceRules` checks the values themselves; the
 * route authorises `leads.source.update`.
 */
class LeadSourceRequest extends FormRequest
{
    use ReadsTextLists;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.LeadSourceRules::NAME_MAX],
            'pipeline_id' => ['nullable', 'integer'],
            'fields' => ['present', 'array', 'list', 'max:'.LeadSourceRules::FIELDS_MAX],
            'fields.*.name' => ['required', 'string', 'max:'.FormFields::NAME_MAX],
            'fields.*.target' => ['required', 'string', 'max:255'],
            'fields.*.label' => ['nullable', 'string', 'max:'.LeadSourceRules::LABEL_MAX],
            'fields.*.required' => ['required', 'boolean'],
            'default_tags' => ['present', 'array', 'list'],
            'default_tags.*' => ['string'],
            'default_channel' => ['nullable', 'string'],
            'captcha' => ['required', 'boolean'],
            'honeypot' => ['nullable', 'string'],
            'allowed_origins' => ['nullable', 'string', 'max:20000'],
            'success_url' => ['nullable', 'string'],
            'submit_label' => ['nullable', 'string'],
            'keep_unfinished' => ['required', 'boolean'],
            'consent_text' => ['nullable', 'string'],
            'finder' => ['required', 'boolean'],
            'finder_fields' => ['present', 'array', 'list'],
            'finder_fields.*' => ['string'],
            'finder_prices' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fields.*.name' => __('field name'),
            'fields.*.target' => __('place'),
            'fields.*.label' => __('label'),
        ];
    }

    public function sourceData(): LeadSourceData
    {
        return new LeadSourceData(
            name: $this->string('name')->toString(),
            pipelineId: $this->filled('pipeline_id') ? $this->integer('pipeline_id') : null,
            fields: $this->fields(),
            defaultTags: array_values(array_filter((array) $this->validated('default_tags'), is_string(...))),
            defaultChannel: $this->text('default_channel'),
            requiresCaptcha: $this->boolean('captcha'),
            honeypot: $this->text('honeypot'),
            allowedOrigins: $this->textList('allowed_origins'),
            successUrl: $this->text('success_url'),
            submitLabel: $this->text('submit_label'),
            keepsUnfinished: $this->boolean('keep_unfinished'),
            consentText: $this->text('consent_text'),
            hasFinder: $this->boolean('finder'),
            finderFields: array_values(array_filter((array) $this->validated('finder_fields'), is_string(...))),
            finderShowsPrices: $this->boolean('finder_prices'),
        );
    }

    /**
     * @return list<FormFieldDefinition>
     */
    private function fields(): array
    {
        $fields = [];

        foreach (array_keys((array) $this->validated('fields')) as $index) {
            $fields[] = new FormFieldDefinition(
                name: $this->string("fields.{$index}.name")->toString(),
                target: $this->string("fields.{$index}.target")->toString(),
                label: $this->text("fields.{$index}.label"),
                isRequired: $this->boolean("fields.{$index}.required"),
            );
        }

        return $fields;
    }

    private function text(string $key): ?string
    {
        return $this->filled($key) ? $this->string($key)->toString() : null;
    }
}
