<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;

/**
 * Single-line text up to `config.max_length` (at most 255) characters,
 * stored trimmed in `value_string`.
 */
class TextType extends BaseType
{
    public const string KEY = 'text';

    public const int MAX_LENGTH = 255;

    /**
     * The setting that lets the quick search find records by this field
     * (DES-0007 K12).
     */
    public const string SEARCHABLE = 'searchable';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Text');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::String;
    }

    public function configRules(): array
    {
        return [
            'config.max_length' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LENGTH],
            'config.'.self::SEARCHABLE => ['nullable', 'boolean'],
        ];
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        $maxLength = $field->configValue('max_length');

        return ['string', 'max:'.(is_int($maxLength) ? min($maxLength, self::MAX_LENGTH) : self::MAX_LENGTH)];
    }

    public function toStorage(mixed $value, CustomField $field): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    public function operators(): array
    {
        return [FilterOperator::Equals, FilterOperator::Contains, FilterOperator::StartsWith, FilterOperator::Empty, FilterOperator::NotEmpty];
    }

    public function input(): string
    {
        return 'text';
    }

    public function display(): string
    {
        return 'text';
    }
}
