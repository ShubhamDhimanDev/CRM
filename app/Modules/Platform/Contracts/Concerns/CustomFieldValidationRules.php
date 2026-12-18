<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Modules\Platform\Contracts\CustomFieldTypeRegistry;
use App\Modules\Platform\Contracts\RecordTypeRegistry;
use App\Modules\Platform\Models\CustomField;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validation rules for a custom field definition (DES-0005 "Custom field
 * definitions"), used by the definition Actions and by the custom fields
 * admin Form Requests (TASK-0030).
 *
 * The entity must be a record type with custom fields, the key a slug that
 * is unique within the entity, and the type registered; `config` and
 * `options` are validated by the type, and `config` may hold only the
 * settings the type declares.
 */
trait CustomFieldValidationRules
{
    /**
     * Get the validation rules used to validate a definition of the given type.
     *
     * @param  int|null  $fieldId  The field being updated; its own key is not "taken"
     * @return array<string, list<mixed>>
     */
    protected function customFieldRules(string $entity, string $type, ?int $fieldId = null): array
    {
        $types = app(CustomFieldTypeRegistry::class);
        $unique = Rule::unique(CustomField::class, 'key')->where('entity', $entity);

        $rules = [
            'entity' => ['required', 'string', Rule::in(array_keys(app(RecordTypeRegistry::class)->withCustomFields()))],
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', $fieldId === null ? $unique : $unique->ignore($fieldId)],
            'label' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', Rule::in($types->keys())],
            'config' => ['nullable', 'array'],
            'options' => ['prohibited'],
            'is_required' => ['boolean'],
            'help_text' => ['nullable', 'string', 'max:255'],
            'group' => ['nullable', 'string', 'max:100'],
            'show_on_documents' => ['boolean'],
        ];

        if (! $types->has($type)) {
            return $rules;
        }

        $typeRules = $types->get($type)->configRules();

        $settings = array_values(array_filter(array_map(
            fn (string $attribute): ?string => Str::startsWith($attribute, 'config.') ? Str::after($attribute, 'config.') : null,
            array_keys($typeRules),
        )));

        $rules['config'] = ['nullable', 'array', $this->onlyDeclaredSettings($type, $settings)];

        return [...$rules, ...$typeRules];
    }

    /**
     * Refuses `config` keys the type does not declare, naming the allowed
     * settings so an admin can correct the definition.
     *
     * @param  list<string>  $settings
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    protected function onlyDeclaredSettings(string $type, array $settings): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($type, $settings): void {
            if (! is_array($value)) {
                return;
            }

            $unknown = array_values(array_diff(array_map(strval(...), array_keys($value)), $settings));

            if ($unknown === []) {
                return;
            }

            $fail($settings === []
                ? __('The :type type has no settings; remove: :unknown.', ['type' => $type, 'unknown' => implode(', ', $unknown)])
                : __('The :type type does not have the setting :unknown; allowed settings: :allowed.', [
                    'type' => $type,
                    'unknown' => implode(', ', $unknown),
                    'allowed' => implode(', ', $settings),
                ]));
        };
    }
}
