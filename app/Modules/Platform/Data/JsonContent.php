<?php

namespace App\Modules\Platform\Data;

/**
 * Compares values as JSON documents. MySQL stores the keys of a JSON object
 * in an order of its own, so a value read back can differ from the value that
 * was saved in key order only; MariaDB and SQLite keep the order.
 */
final class JsonContent
{
    /**
     * Whether both hold the same content: types and the order of lists count,
     * the order of keys does not.
     */
    public static function same(mixed $first, mixed $second): bool
    {
        return self::sorted($first) === self::sorted($second);
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        ksort($value);

        return array_map(self::sorted(...), $value);
    }
}
