<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\CustomFields;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Imports\ImportField;
use App\Modules\Platform\Data\Imports\ImportRow;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Enums\CustomFieldStorage;
use App\Modules\Platform\Enums\DateFormat;
use App\Modules\Platform\Models\CustomField;
use DateTimeImmutable;
use Illuminate\Validation\ValidationException;

/**
 * The custom fields of a record type for its importer: the fields a column
 * can go to, as `cf.<key>`, and a row's texts in the shape each field takes.
 * A text that does not fit stays as it is, so that saving it tells why; only
 * a date that cannot be read is refused here.
 */
class ImportCustomFields
{
    private const string PREFIX = 'cf.';

    public function __construct(
        private readonly CustomFields $customFields,
        private readonly Settings $settings,
    ) {}

    /**
     * @return list<ImportField>
     */
    public function fields(string $recordType, string $group): array
    {
        return array_values($this->customFields->definitions($recordType)
            ->map(fn (CustomField $field): ImportField => new ImportField(
                key: self::PREFIX.$field->key,
                label: $field->label,
                group: $group,
                isRequired: $field->is_required,
            ))
            ->all());
    }

    /**
     * The row's custom field values by field key, without the empty ones.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when a text is no date
     */
    public function values(string $recordType, ImportRow $row): array
    {
        $values = [];

        foreach ($this->customFields->definitions($recordType) as $field) {
            $text = $row->text(self::PREFIX.$field->key);

            if ($text !== null) {
                $values[$field->key] = $this->value($field, $text, $row);
            }
        }

        return $values;
    }

    /**
     * A number as people type it, such as `$1,250.50`, without the currency
     * sign and the thousands separators.
     */
    public static function number(string $text): string
    {
        $number = (string) preg_replace('/^(-?)\p{Sc}\s*/u', '$1', trim($text));

        return preg_match('/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/D', $number) === 1 ? str_replace(',', '', $number) : $number;
    }

    private function value(CustomField $field, string $text, ImportRow $row): mixed
    {
        return match ($field->fieldType()->storage()) {
            CustomFieldStorage::Boolean => filter_var($text, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $text,
            CustomFieldStorage::Number => self::number($text),
            CustomFieldStorage::Date => $this->date($field, $text),
            CustomFieldStorage::Multi => array_values(array_unique(array_map(fn (string $item): string => $this->option($field, $item), $row->items(self::PREFIX.$field->key)))),
            CustomFieldStorage::String => $this->option($field, $text),
        };
    }

    /**
     * A date with a four-digit year, with or without a time: `2026-12-23`, or
     * the day and month in the order of the install's date format. Without
     * such an order only a date that can be read one way is taken.
     *
     * @return string|null `Y-m-d`; null when the text cannot be read as a date
     */
    public function day(string $text): ?string
    {
        $format = $this->settings->get(RegionalSettings::class)->date_format;

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/D', $text, $parts) === 1) {
            [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
        } elseif (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:[ T].*)?$#D', $text, $parts) === 1) {
            [$first, $second, $year] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];
            [$day, $month] = match (true) {
                $format === DateFormat::MonthDayYear => [$second, $first],
                $format !== DateFormat::YearMonthDay, $first > 12 => [$first, $second],
                $second > 12 => [$second, $first],
                default => [0, 0],
            };
        } else {
            return null;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /**
     * @throws ValidationException keyed `custom_fields.<key>`
     */
    private function date(CustomField $field, string $text): string
    {
        $format = $this->settings->get(RegionalSettings::class)->date_format;

        return $this->day($text) ?? throw ValidationException::withMessages(['custom_fields.'.$field->key => __('The :attribute must be a date such as :example.', [
            'attribute' => $field->label,
            'example' => implode(' '.__('or').' ', array_unique(['2026-12-23', (new DateTimeImmutable('2026-12-23'))->format($format->phpFormat())])),
        ])]);
    }

    /**
     * A file often holds an option's label; the field stores its value.
     */
    private function option(CustomField $field, string $text): string
    {
        if (! $field->fieldType()->usesOptions()) {
            return $text;
        }

        $options = $field->optionValues();

        return array_find($options, fn (string $value): bool => $value === $text)
            ?? array_find($options, fn (string $value): bool => mb_strtolower($field->optionLabel($value) ?? $value) === mb_strtolower($text))
            ?? $text;
    }
}
