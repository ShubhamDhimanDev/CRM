<?php

namespace App\Modules\Pipelines\Actions;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pipeline and stage keys (DES-0007 "Pipelines"): snake_case slugs of at
 * most 64 characters that never change. A given key (from a pack) must be
 * well formed and free; a generated one is the name's slug with `_2`,
 * `_3`, ... added until it is free.
 */
class PipelineKeys
{
    public const string PATTERN = '/^[a-z][a-z0-9_]*$/D';

    public const int MAX_LENGTH = 64;

    /**
     * @param  Closure(string): bool  $isTaken
     *
     * @throws ValidationException keyed by `$field` when a given key is malformed or taken
     */
    public function keyFor(?string $given, string $name, Closure $isTaken, string $fallback, string $field = 'key'): string
    {
        if ($given !== null) {
            if (strlen($given) > self::MAX_LENGTH || preg_match(self::PATTERN, $given) !== 1) {
                throw ValidationException::withMessages([$field => __('The key must be lower-case letters, digits and underscores, starting with a letter.')]);
            }

            if ($isTaken($given)) {
                throw ValidationException::withMessages([$field => __('The key [:key] is already used.', ['key' => $given])]);
            }

            return $given;
        }

        $base = Str::slug(Str::ascii($name), '_');
        $base = preg_match('/^[a-z]/', $base) === 1 ? $base : $fallback.($base === '' ? '' : '_'.$base);
        $base = rtrim(substr($base, 0, self::MAX_LENGTH - 4), '_');
        $key = $base;

        for ($suffix = 2; $isTaken($key); $suffix++) {
            $key = $base.'_'.$suffix;
        }

        return $key;
    }
}
