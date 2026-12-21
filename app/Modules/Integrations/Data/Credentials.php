<?php

namespace App\Modules\Integrations\Data;

use JsonSerializable;
use LogicException;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * The secret values of a connection (API keys, tokens, signing secrets),
 * keyed by provider field (DES-0004 "Secrets handling").
 *
 * A wrapper, so plain values never travel as a bare array: dumping
 * (`dump`, `dd`, `var_dump`, `print_r`, `var_export`, stack traces with
 * arguments) and JSON show at most the keys with `[redacted]`, and
 * serialising throws, so the values cannot end up in a queued payload, a
 * cache entry or a session. The values sit in PHP's
 * `SensitiveParameterValue`, because `__debugInfo()` alone does not hide a
 * private property from Symfony's dumper or `var_export`.
 * Only `reveal()` returns them, for the encrypted column and for adapters.
 */
final class Credentials implements JsonSerializable
{
    /**
     * Shown instead of a value.
     */
    public const string REDACTED = '[redacted]';

    /**
     * The shortest value `redact()` looks for, so a short value cannot blank
     * out ordinary words.
     */
    private const int MIN_REDACTED_LENGTH = 4;

    /**
     * Holds the non-empty values keyed by field; read them with `reveal()`.
     */
    private readonly SensitiveParameterValue $values;

    /**
     * @param  array<array-key, mixed>  $values  Field values; empty and non-string values are dropped
     */
    public function __construct(#[SensitiveParameter] array $values = [])
    {
        $this->values = new SensitiveParameterValue(array_filter(
            $values,
            fn (mixed $value, int|string $key): bool => is_string($key) && is_string($value) && $value !== '',
            ARRAY_FILTER_USE_BOTH,
        ));
    }

    public function get(string $key): ?string
    {
        return $this->reveal()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->reveal());
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->reveal());
    }

    public function isEmpty(): bool
    {
        return $this->reveal() === [];
    }

    /**
     * Only the given fields.
     *
     * @param  list<string>  $keys
     */
    public function only(array $keys): self
    {
        return new self(array_intersect_key($this->reveal(), array_flip($keys)));
    }

    /**
     * These values with the given ones on top; fields missing from the
     * changes keep their value.
     */
    public function merge(#[SensitiveParameter] self $changes): self
    {
        return new self([...$this->reveal(), ...$changes->reveal()]);
    }

    /**
     * The fields whose value differs between the two sets (added, removed or changed).
     *
     * @return list<string>
     */
    public function changedKeys(#[SensitiveParameter] self $other): array
    {
        $changed = [];

        foreach (array_unique([...$this->keys(), ...$other->keys()]) as $key) {
            $mine = $this->get($key);
            $theirs = $other->get($key);

            if ($mine === null || $theirs === null ? $mine !== $theirs : ! hash_equals($mine, $theirs)) {
                $changed[] = $key;
            }
        }

        sort($changed);

        return $changed;
    }

    /**
     * The plain values, for the encrypted column and for adapters only.
     *
     * @return array<string, string>
     */
    public function reveal(): array
    {
        /** @var array<string, string> $values */
        $values = $this->values->getValue();

        return $values;
    }

    /**
     * The text with every value replaced by `[redacted]`, for messages that
     * may echo a credential back (a provider error, an exception message).
     * The JSON-escaped, URL-encoded and base64 forms are replaced too,
     * base64 also when the value is only part of what was encoded, as in
     * basic auth. A value the provider cut short is not recognised, so an
     * adapter should report a status and an error code, not the raw reply.
     */
    public function redact(string $text): string
    {
        $forms = [];
        $base64Cores = [];

        foreach ($this->reveal() as $value) {
            if (mb_strlen($value) >= self::MIN_REDACTED_LENGTH) {
                array_push($forms, $value, rawurlencode($value), urlencode($value), ...self::jsonForms($value));
                array_push($base64Cores, ...self::base64Cores($value));
            }
        }

        usort($forms, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return self::redactBase64(str_ireplace($forms, self::REDACTED, $text), $base64Cores);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return $this->masked();
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return $this->masked();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws LogicException always: credentials are stored only in the encrypted column
     */
    public function __serialize(): array
    {
        throw new LogicException('Credentials cannot be serialised; store them on the connection, which encrypts them.');
    }

    /**
     * @return array<string, string>
     */
    private function masked(): array
    {
        return array_fill_keys($this->keys(), self::REDACTED);
    }

    /**
     * The value as it appears inside a JSON string, with and without escaped
     * slashes and unicode; none for a value that is not valid UTF-8.
     *
     * @return list<string>
     */
    private static function jsonForms(#[SensitiveParameter] string $value): array
    {
        $forms = [];

        foreach ([0, JSON_UNESCAPED_SLASHES, JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE] as $flags) {
            $json = json_encode($value, $flags);

            if ($json !== false) {
                $forms[] = substr($json, 1, -1);
            }
        }

        return $forms;
    }

    /**
     * The base64 characters that depend on the value alone, for each of the
     * three positions it can take in a longer encoded text. The characters
     * at its edges mix in its neighbours' bits, so they are left out.
     *
     * @return list<string>
     */
    private static function base64Cores(#[SensitiveParameter] string $value): array
    {
        $cores = [];

        foreach ([0 => 0, 1 => 2, 2 => 3] as $offset => $mixedCharacters) {
            $encoded = rtrim(base64_encode(str_repeat("\0", $offset).$value), '=');
            $endsCleanly = ($offset + strlen($value)) % 3 === 0;

            $cores[] = substr($encoded, $mixedCharacters, $endsCleanly ? null : -1);
        }

        return $cores;
    }

    /**
     * The text with every base64 token that holds one of the cores replaced
     * as a whole; URL-safe, URL-encoded and JSON-escaped tokens included.
     *
     * @param  list<string>  $cores
     */
    private static function redactBase64(string $text, #[SensitiveParameter] array $cores): string
    {
        if ($cores === []) {
            return $text;
        }

        return preg_replace_callback(
            '/[A-Za-z0-9+\/\\\\%_-]{4,}={0,2}/',
            function (array $match) use ($cores): string {
                $token = strtr(rawurldecode(str_replace('\\', '', $match[0])), '-_', '+/');

                return array_any($cores, fn (string $core): bool => str_contains($token, $core)) ? self::REDACTED : $match[0];
            },
            $text,
        ) ?? self::REDACTED;
    }
}
