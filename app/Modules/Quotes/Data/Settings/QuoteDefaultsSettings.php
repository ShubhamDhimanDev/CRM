<?php

namespace App\Modules\Quotes\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `quotes.defaults` (DES-0009 "Permissions, settings, packs, events"):
 * for how many days a quote is valid after it is sent, and the introduction
 * and terms a new quote starts with. A quote keeps the texts it was made
 * with.
 */
final class QuoteDefaultsSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int VALID_DAYS_DEFAULT = 30;

    public const int VALID_DAYS_MAX = 365;

    public const int TEXT_MAX = 5000;

    public function __construct(
        public readonly int $valid_days,
        public readonly ?string $intro,
        public readonly ?string $terms,
    ) {}

    public static function group(): string
    {
        return 'quotes.defaults';
    }

    public static function defaults(): array
    {
        return ['valid_days' => self::VALID_DAYS_DEFAULT, 'intro' => null, 'terms' => null];
    }

    public static function rules(): array
    {
        return [
            'valid_days' => ['required', 'integer', 'between:1,'.self::VALID_DAYS_MAX],
            'intro' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
            'terms' => ['nullable', 'string', 'max:'.self::TEXT_MAX],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $days = self::intValue($values['valid_days'], self::VALID_DAYS_DEFAULT);

        return new self(
            $days >= 1 && $days <= self::VALID_DAYS_MAX ? $days : self::VALID_DAYS_DEFAULT,
            self::nullableString($values['intro']),
            self::nullableString($values['terms']),
        );
    }

    public function toArray(): array
    {
        return ['valid_days' => $this->valid_days, 'intro' => $this->intro, 'terms' => $this->terms];
    }
}
