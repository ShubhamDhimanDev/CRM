<?php

namespace App\Modules\Platform\Enums;

/**
 * The paper documents are laid out for (`platform.documents.paper_size`).
 */
enum PaperSize: string
{
    case A4 = 'a4';
    case Letter = 'letter';

    /**
     * Countries that print on US Letter.
     *
     * @var list<string>
     */
    private const array LETTER_COUNTRIES = ['US', 'CA', 'MX', 'PH'];

    /**
     * The usual size in a country.
     *
     * @param  string|null  $country  ISO 3166-1 alpha-2
     */
    public static function forCountry(?string $country): self
    {
        return in_array($country, self::LETTER_COUNTRIES, true) ? self::Letter : self::A4;
    }

    public function label(): string
    {
        return match ($this) {
            self::A4 => 'A4',
            self::Letter => 'US Letter',
        };
    }
}
