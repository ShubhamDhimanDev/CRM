<?php

namespace App\Modules\Platform\Contracts\Concerns;

/**
 * Type-safe readers for `SettingsGroup::fromArray()`.
 *
 * Stored payloads are validated before they are saved, but a payload written
 * by an older release may hold a value of another type. These helpers turn
 * any value into the property's type or fall back to the given default, so
 * reading settings never fails.
 */
trait ReadsSettingsValues
{
    protected static function stringValue(mixed $value, string $default): string
    {
        return is_string($value) || is_int($value) ? (string) $value : $default;
    }

    protected static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    protected static function intValue(mixed $value, int $default): int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : $default;
    }

    protected static function boolValue(mixed $value, bool $default): bool
    {
        return is_bool($value) ? $value : (filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default);
    }

    /**
     * @return list<string>
     */
    protected static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map(strval(...), array_filter($value, fn (mixed $item): bool => is_string($item) && $item !== '')));
    }

    /**
     * @return list<int>
     */
    protected static function intList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_map(intval(...), array_filter($value, fn (mixed $item): bool => is_int($item) || (is_string($item) && ctype_digit($item)))));
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function arrayValue(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
