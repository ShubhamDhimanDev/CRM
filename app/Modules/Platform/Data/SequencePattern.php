<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Enums\ResetPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The pattern of a document number, for example `INV-{YYYY}-{SEQ:5}`
 * (DES-0009 "Numbering"): one `{SEQ}`, or `{SEQ:n}` padded with zeros to n
 * digits, and any of `{YYYY}`, `{YY}`, `{MM}` and plain text.
 */
final readonly class SequencePattern
{
    /**
     * The `number` columns of the documents are `string(50)`.
     */
    public const int NUMBER_MAX = 50;

    /**
     * Digits of the largest number a sequence can reach.
     */
    private const int SEQUENCE_DIGITS = 20;

    private const string TOKENS = '/\{(YYYY|YY|MM|SEQ(?::([1-9]\d?))?)\}/';

    private function __construct(public string $pattern) {}

    /**
     * @throws InvalidArgumentException with a message people can act on
     */
    public static function of(string $pattern): self
    {
        $text = (string) preg_replace(self::TOKENS, '', $pattern);

        if (preg_match('/^[A-Za-z0-9\-\/._]*$/D', $text) !== 1) {
            throw new InvalidArgumentException(__('Use only letters, digits, - / . _ and the codes {SEQ}, {SEQ:5}, {YYYY}, {YY} and {MM}.'));
        }

        if (preg_match_all('/\{SEQ[:}]/', $pattern) !== 1) {
            throw new InvalidArgumentException(__('Use {SEQ} or {SEQ:5} once, for the number itself.'));
        }

        $longest = strlen(self::replace($pattern, str_repeat('9', self::SEQUENCE_DIGITS), CarbonImmutable::now()));

        if ($longest > self::NUMBER_MAX) {
            throw new InvalidArgumentException(__('The pattern is too long: a number may have at most :max characters, and this one could reach :length.', ['max' => self::NUMBER_MAX, 'length' => $longest]));
        }

        return new self($pattern);
    }

    /**
     * The document number for a place in the sequence.
     *
     * @param  CarbonImmutable  $date  In the install timezone
     */
    public function render(int $number, CarbonImmutable $date): string
    {
        return self::replace($this->pattern, (string) $number, $date);
    }

    /**
     * Whether numbers stay different when the sequence starts at 1 again: the
     * pattern must then name the period.
     */
    public function fits(ResetPeriod $resetPeriod): bool
    {
        $hasYear = str_contains($this->pattern, '{YYYY}') || str_contains($this->pattern, '{YY}');

        return match ($resetPeriod) {
            ResetPeriod::Never => true,
            ResetPeriod::Yearly => $hasYear,
            ResetPeriod::Monthly => $hasYear && str_contains($this->pattern, '{MM}'),
        };
    }

    private static function replace(string $pattern, string $number, CarbonImmutable $date): string
    {
        return (string) preg_replace_callback(self::TOKENS, fn (array $token): string => match ($token[1]) {
            'YYYY' => $date->format('Y'),
            'YY' => $date->format('y'),
            'MM' => $date->format('m'),
            default => str_pad($number, (int) ($token[2] ?? 0), '0', STR_PAD_LEFT),
        }, $pattern);
    }
}
