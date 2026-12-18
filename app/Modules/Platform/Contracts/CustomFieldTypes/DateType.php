<?php

namespace App\Modules\Platform\Contracts\CustomFieldTypes;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\FilterOperator;
use App\Modules\Platform\Models\CustomField;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Fluent;
use Illuminate\Validation\Rule;

/**
 * A calendar date, submitted and stored as a `Y-m-d` string in
 * `value_date` (DES-0005 "Dates": never through Eloquent's date cast).
 *
 * `config.min` and `config.max` are absolute (`2026-01-31`) or relative to
 * today in the install timezone (`today`, `today +30 days`, `today -1 year`).
 */
class DateType extends BaseType
{
    public const string FORMAT = 'Y-m-d';

    /**
     * An absolute date, or `today` with an optional whole-unit offset.
     */
    public const string BOUND_PATTERN = '/^(?:\d{4}-\d{2}-\d{2}|today(?: [+-]\d{1,4} (?:day|week|month|year)s?)?)$/';

    public function key(): string
    {
        return 'date';
    }

    public function label(): string
    {
        return __('Date');
    }

    public function storage(): CustomFieldStorage
    {
        return CustomFieldStorage::Date;
    }

    public function configRules(): array
    {
        $validBound = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && preg_match(self::BOUND_PATTERN, $value) === 1 && ! str_starts_with($value, 'today') && ! self::isDate($value)) {
                $fail(__('The :attribute is not a valid date.'));
            }
        };

        return [
            'config.min' => ['nullable', 'string', 'regex:'.self::BOUND_PATTERN, $validBound],
            'config.max' => [
                'nullable',
                'string',
                'regex:'.self::BOUND_PATTERN,
                $validBound,
                Rule::when(
                    fn (Fluent $input): bool => self::isAbsoluteBound($input->get('config.min')) && self::isAbsoluteBound($input->get('config.max')),
                    ['after_or_equal:config.min'],
                ),
            ],
        ];
    }

    public function valueRules(CustomField $field, mixed $currentValue = null): array
    {
        $rules = ['string', 'date_format:'.self::FORMAT];

        $min = $field->configValue('min');
        $max = $field->configValue('max');

        if (is_string($min) && $min !== '') {
            $rules[] = 'after_or_equal:'.$this->resolveBound($min);
        }

        if (is_string($max) && $max !== '') {
            $rules[] = 'before_or_equal:'.$this->resolveBound($max);
        }

        return $rules;
    }

    public function toStorage(mixed $value, CustomField $field): ?string
    {
        return is_string($value) && self::isDate(trim($value)) ? trim($value) : null;
    }

    public function fromStorage(mixed $stored, CustomField $field): ?string
    {
        return is_string($stored) && $stored !== '' ? substr($stored, 0, 10) : null;
    }

    public function format(mixed $value, CustomField $field, RegionalSettings $regional): string
    {
        if (! is_string($value) || ! self::isDate($value)) {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $value);

        return $date === false ? $value : $date->format($regional->date_format->phpFormat());
    }

    public function operators(): array
    {
        return [
            FilterOperator::On,
            FilterOperator::Before,
            FilterOperator::After,
            FilterOperator::Between,
            FilterOperator::Today,
            FilterOperator::LastDays,
            FilterOperator::NextDays,
            FilterOperator::Empty,
            FilterOperator::NotEmpty,
        ];
    }

    public function input(): string
    {
        return 'date';
    }

    public function display(): string
    {
        return 'date';
    }

    /**
     * A config bound as a `Y-m-d` date; relative bounds resolve against
     * today in the install timezone.
     */
    public function resolveBound(string $bound): string
    {
        if (! str_starts_with($bound, 'today')) {
            return $bound;
        }

        $timezone = app(Settings::class)->get(RegionalSettings::class)->timezone;
        $offset = trim(substr($bound, 5));
        $today = CarbonImmutable::now($timezone)->startOfDay();

        return ($offset === '' ? $today : $today->modify($offset))->format(self::FORMAT);
    }

    /**
     * Whether a config bound is an absolute, real date. Relative bounds are
     * not compared: `today +1 year` and `2027-06-30` swap order over time.
     */
    public static function isAbsoluteBound(mixed $bound): bool
    {
        return is_string($bound) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $bound) === 1 && self::isDate($bound);
    }

    /**
     * Whether the string is a real calendar date in `Y-m-d` form.
     */
    public static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $value);

        return $date !== false && $date->format(self::FORMAT) === $value;
    }
}
