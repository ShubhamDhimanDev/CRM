<?php

namespace App\Modules\Automation\Data;

use App\Modules\Automation\Enums\ParamFieldType;

/**
 * One parameter of a rule step as administrators see and change it
 * (`Contracts\Action::paramFields()`).
 */
final readonly class ParamField
{
    /**
     * @param  string  $name  The parameter, a key of `paramRules()` without a dot
     * @param  list<array{value: string, label: string}>  $options  The choices of a `Select`
     */
    public function __construct(
        public string $name,
        public string $label,
        public ParamFieldType $type = ParamFieldType::Text,
        public array $options = [],
        public ?string $description = null,
    ) {}

    /**
     * The value in words; null when there is none.
     */
    public function valueLabel(mixed $value): ?string
    {
        if ($this->type === ParamFieldType::Switch) {
            return $value === true ? __('Yes') : __('No');
        }

        if (! is_scalar($value) || $value === '') {
            return null;
        }

        foreach ($this->options as $option) {
            if ($option['value'] === (string) $value) {
                return $option['label'];
            }
        }

        return (string) $value;
    }
}
