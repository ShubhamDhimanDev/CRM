<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Contracts\Importer;
use App\Modules\Platform\Data\Imports\ImportField;
use Illuminate\Validation\ValidationException;

/**
 * Checks what a user chose for an import (DES-0007 "Importers"): when it
 * starts, and again before each part of it, because a custom field, user or
 * pipeline may have gone meanwhile.
 */
class ImportRules
{
    /**
     * The field of each mapped column, by the column's position from 0.
     *
     * @param  User  $user  Who imports
     * @param  array<array-key, mixed>  $mapping
     * @return non-empty-array<int, string>
     *
     * @throws ValidationException keyed `mapping` or `mapping.<position>`
     */
    public function mapping(Importer $importer, User $user, int $columnCount, array $mapping): array
    {
        $fields = array_column($importer->fields($user), null, 'key');
        $mapped = [];

        foreach ($mapping as $position => $key) {
            if ($key === null || $key === '') {
                continue;
            }

            $field = is_string($key) ? $fields[$key] ?? null : null;

            if (! is_int($position) || $position < 0 || $position >= $columnCount || $field === null) {
                throw ValidationException::withMessages(['mapping.'.$position => __('Choose a field from the list.')]);
            }

            if (! $field->takesSeveral && in_array($key, $mapped, true)) {
                throw ValidationException::withMessages(['mapping.'.$position => __(':field already has a column.', ['field' => $field->label])]);
            }

            $mapped[$position] = $key;
        }

        $identifying = $importer->identifyingFields();

        if ($mapped === [] || array_intersect($identifying, $mapped) === []) {
            $labels = array_map(fn (string $key): string => ($fields[$key] ?? new ImportField($key, $key, ''))->label, $identifying);

            throw ValidationException::withMessages(['mapping' => __('Choose a column for at least one of: :fields.', ['fields' => implode(', ', $labels)])]);
        }

        ksort($mapped);

        return $mapped;
    }

    /**
     * Every option of the importer with its value.
     *
     * @param  array<array-key, mixed>  $options
     * @return array<string, string|bool|null>
     *
     * @throws ValidationException keyed `options.<key>`
     */
    public function options(Importer $importer, array $options): array
    {
        $chosen = [];

        foreach ($importer->options() as $option) {
            $value = array_key_exists($option->key, $options) ? $options[$option->key] : $option->default;

            if ($option->isYesOrNo()) {
                $chosen[$option->key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);

                continue;
            }

            $value = is_scalar($value) && $value !== '' ? (string) $value : null;

            if ($value === null ? $option->emptyLabel === null : ! in_array($value, array_column($option->choices ?? [], 'value'), true)) {
                throw ValidationException::withMessages(['options.'.$option->key => __('Choose an option from the list: :option.', ['option' => $option->label])]);
            }

            $chosen[$option->key] = $value;
        }

        return $chosen;
    }
}
