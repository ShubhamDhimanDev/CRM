<?php

namespace App\Modules\Platform\Http\Requests\Admin;

use App\Modules\Platform\Contracts\Concerns\CustomFieldValidationRules;
use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Data\CustomFieldData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * What the forms for a new and an existing custom field share (DES-0005,
 * TASK-0030). It tidies the input before the type's own rules see it:
 * empty settings are left out, whole numbers become integers (the types
 * ignore a limit stored as text), and a new option gets its permanent
 * `value` from its label. The route authorises
 * `platform.custom_field.update`; the Actions validate again on fresh data.
 */
abstract class CustomFieldRequest extends FormRequest
{
    use CustomFieldValidationRules;

    /**
     * The longest key or option value made from a label, leaving room for a
     * number that makes it unique.
     */
    private const int SLUG_LENGTH = 58;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * The type key of the field; an empty string when none was chosen.
     */
    abstract protected function fieldType(): string;

    /**
     * The record type of the field.
     */
    abstract protected function entity(): string;

    /**
     * The key of the field, chosen or made from its label.
     */
    abstract protected function fieldKey(): string;

    public function toData(): CustomFieldData
    {
        /** @var array{config?: array<string, mixed>|null, options?: list<array{value: string, label: string, colour?: string|null, archived?: bool}>|null, help_text?: string|null, group?: string|null} $values */
        $values = $this->validated();

        return new CustomFieldData(
            entity: $this->entity(),
            key: $this->fieldKey(),
            label: $this->string('label')->toString(),
            type: $this->fieldType(),
            config: $values['config'] ?? null,
            options: $values['options'] ?? null,
            isRequired: $this->boolean('is_required'),
            helpText: $values['help_text'] ?? null,
            group: $values['group'] ?? null,
            showOnDocuments: $this->boolean('show_on_documents'),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => __('Choose a type.'),
            'options.required' => __('Add at least one option.'),
            'key.regex' => __('Use lower-case letters, numbers and underscores, starting with a letter.'),
            'key.unique' => __('Another field, maybe an archived one, already has this key.'),
            'config.min.regex' => __('Enter a date such as 2026-01-31, or today, or today +30 days.'),
            'config.max.regex' => __('Enter a date such as 2026-01-31, or today, or today +30 days.'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'label' => __('name'),
            'group' => __('section'),
            'config.max_length' => __('longest text'),
            'config.min' => __('lowest value'),
            'config.max' => __('highest value'),
            'config.decimals' => __('decimal places'),
            'config.max_selections' => __('most options'),
            'options.*.label' => __('option name'),
            'options.*.colour' => __('option colour'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $config = $this->input('config');
        $options = $this->input('options');

        $this->merge([
            'config' => is_array($config) ? $this->tidyConfig($config) : $config,
            'options' => is_array($options) ? $this->tidyOptions($options) : $options,
        ]);
    }

    /**
     * A slug of the text with underscores that is not taken yet.
     *
     * @param  list<string>  $taken
     */
    protected function freeSlug(string $text, string $fallback, array $taken): string
    {
        $base = trim(Str::substr(Str::slug($text, '_'), 0, self::SLUG_LENGTH), '_');
        $base = $base === '' ? $fallback : $base;
        $slug = $base;

        for ($number = 2; in_array($slug, $taken, true); $number++) {
            $slug = $base.'_'.$number;
        }

        return $slug;
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return array<array-key, mixed>|null
     */
    private function tidyConfig(array $config): ?array
    {
        $types = app(CustomFieldTypeRegistry::class);
        $rules = $types->has($this->fieldType()) ? $types->get($this->fieldType())->configRules() : [];
        $tidied = [];

        foreach ($config as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $isNumber = array_intersect(['integer', 'numeric'], $rules['config.'.$name] ?? []) !== [];
            $integer = $isNumber ? filter_var($value, FILTER_VALIDATE_INT) : false;

            $tidied[$name] = $integer === false ? $value : $integer;
        }

        return $tidied === [] ? null : $tidied;
    }

    /**
     * Anything that is not an option stays as it is, for the rules to refuse.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<mixed>
     */
    private function tidyOptions(array $options): array
    {
        $taken = array_values(array_filter(array_column($options, 'value'), is_string(...)));
        $tidied = [];

        foreach ($options as $option) {
            if (! is_array($option)) {
                $tidied[] = $option;

                continue;
            }

            $label = is_string($option['label'] ?? null) ? $option['label'] : '';

            if (($option['value'] ?? null) === null || $option['value'] === '') {
                $option['value'] = $this->freeSlug($label, 'option', $taken);
                $taken[] = $option['value'];
            }

            if (($option['colour'] ?? null) === null) {
                unset($option['colour']);
            }

            if (array_key_exists('archived', $option) && ! filter_var($option['archived'], FILTER_VALIDATE_BOOLEAN)) {
                unset($option['archived']);
            }

            $tidied[] = $option;
        }

        return $tidied;
    }
}
