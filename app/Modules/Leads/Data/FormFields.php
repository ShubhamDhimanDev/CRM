<?php

namespace App\Modules\Leads\Data;

/**
 * The fields of a form post as they are stored in `lead_submissions.payload`
 * (DES-0007 "Lead capture"). Websites send anything, so nested names become
 * `parent.child`, only text, numbers and yes-or-no values are kept (alone or
 * in a list), and there is a limit to how many.
 */
final class FormFields
{
    public const int FIELDS_MAX = 200;

    public const int LIST_MAX = 100;

    public const int NAME_MAX = 150;

    /**
     * @param  array<array-key, mixed>  $input
     * @return array<string, string|int|float|bool|list<string|int|float|bool>>
     */
    public static function clean(array $input): array
    {
        $fields = [];
        self::collect($input, '', $fields);

        return $fields;
    }

    /**
     * A field name as it is stored, for names an administrator cannot shorten.
     */
    public static function name(string $name): string
    {
        return mb_substr(trim(mb_scrub($name)), 0, self::NAME_MAX);
    }

    /**
     * A field name for comparing: PHP turns dots and spaces in the names of
     * posted fields into underscores and brackets into nesting, so
     * `form[first name]`, `form.first name` and `form_first_name` are the
     * same field.
     */
    public static function comparableName(string $name): string
    {
        return trim((string) preg_replace('/[\s.\[\]]+/', '_', $name), '_');
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  array<string, string|int|float|bool|list<string|int|float|bool>>  $fields
     */
    private static function collect(array $input, string $prefix, array &$fields): void
    {
        foreach ($input as $name => $value) {
            if (count($fields) >= self::FIELDS_MAX) {
                return;
            }

            $name = $prefix.mb_scrub((string) $name);

            if (is_array($value) && ! array_is_list($value)) {
                self::collect($value, $name.'.', $fields);

                continue;
            }

            $value = is_array($value) ? self::cleanList($value) : self::cleanValue($value);

            if ($name !== '' && mb_strlen($name) <= self::NAME_MAX && $value !== null && $value !== []) {
                $fields[$name] = $value;
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return list<string|int|float|bool>
     */
    private static function cleanList(array $values): array
    {
        $clean = [];

        foreach (array_slice($values, 0, self::LIST_MAX) as $value) {
            $value = self::cleanValue($value);

            if ($value !== null) {
                $clean[] = $value;
            }
        }

        return $clean;
    }

    private static function cleanValue(mixed $value): string|int|float|bool|null
    {
        if (is_string($value)) {
            $value = trim(mb_scrub($value));

            return $value === '' ? null : $value;
        }

        return is_int($value) || is_float($value) || is_bool($value) ? $value : null;
    }
}
