<?php

namespace App\Modules\Leads\Queries;

use App\Modules\Leads\Data\ScoringRule;
use App\Modules\Leads\Data\Settings\LeadChannelsSettings;
use App\Modules\Leads\Enums\LeadResponse;
use App\Modules\Leads\Enums\ScoringRuleKind;
use App\Modules\Leads\Models\LeadSource;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Models\CustomField;

/**
 * What a scoring rule can look at (DES-0021 "Scoring"): the channels, the
 * sources, the ways a customer responds, and the custom fields of deals with
 * options, a number or yes and no. Texts and dates give no points.
 */
class ScoringChoices
{
    public function __construct(
        private readonly Settings $settings,
        private readonly CustomFields $customFields,
    ) {}

    /**
     * @return array{channels: list<array{value: string, label: string}>, sources: list<array{value: string, label: string}>, responses: list<array{value: string, label: string}>, fields: list<array{key: string, label: string, isNumber: bool, options: list<array{value: string, label: string}>}>}
     */
    public function handle(): array
    {
        $fields = [];

        foreach ($this->customFields->definitions(Deal::ALIAS) as $field) {
            if ($this->isNumber($field) || $this->options($field) !== []) {
                $fields[] = ['key' => $field->key, 'label' => $field->label, 'isNumber' => $this->isNumber($field), 'options' => $this->options($field)];
            }
        }

        return [
            'channels' => $this->channels(),
            'sources' => $this->sources(),
            'responses' => array_map(fn (LeadResponse $response): array => ['value' => $response->value, 'label' => __($response->label())], LeadResponse::cases()),
            'fields' => $fields,
        ];
    }

    /**
     * Why the rule could never fit a lead; null when it can.
     */
    public function problemWith(ScoringRule $rule): ?string
    {
        if ($rule->kind === ScoringRuleKind::Field) {
            $field = $rule->field === null ? null : $this->customFields->field(Deal::ALIAS, $rule->field);

            if ($field === null || $field->isArchived() || (! $this->isNumber($field) && $this->options($field) === [])) {
                return __('Choose a field from the list.');
            }

            if ($this->isNumber($field)) {
                if ($rule->atLeast !== null) {
                    return null;
                }

                return __('Enter the number the answer has to reach.');
            }

            $allowed = $this->options($field);
        } else {
            $allowed = match ($rule->kind) {
                ScoringRuleKind::Channel => $this->channels(),
                ScoringRuleKind::Source => $this->sources(),
                ScoringRuleKind::Response => array_map(fn (LeadResponse $response): array => ['value' => $response->value], LeadResponse::cases()),
            };
        }

        if ($rule->values !== [] && array_diff($rule->values, array_column($allowed, 'value')) === []) {
            return null;
        }

        return __('Choose at least one from the list.');
    }

    public function isNumber(CustomField $field): bool
    {
        return $field->fieldType()->storage() === CustomFieldStorage::Number;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function options(CustomField $field): array
    {
        $type = $field->fieldType();

        if ($type->storage() === CustomFieldStorage::Boolean) {
            return [['value' => '1', 'label' => __('Yes')], ['value' => '0', 'label' => __('No')]];
        }

        return array_map(
            fn (string $value): array => ['value' => $value, 'label' => $field->optionLabel($value) ?? $value],
            $type->usesOptions() ? $field->optionValues() : [],
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function channels(): array
    {
        return array_map(
            fn (array $channel): array => ['value' => $channel['key'], 'label' => $channel['label']],
            $this->settings->get(LeadChannelsSettings::class)->channels,
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function sources(): array
    {
        $sources = [];

        foreach (LeadSource::query()->whereNull('archived_at')->orderBy('name')->get(['id', 'name']) as $source) {
            $sources[] = ['value' => (string) $source->id, 'label' => $source->name];
        }

        return $sources;
    }
}
