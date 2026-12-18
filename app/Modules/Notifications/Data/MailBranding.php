<?php

namespace App\Modules\Notifications\Data;

/**
 * The brand values the branded mail layout shows (DES-0008 "Staff
 * notifications", DES-0002 `platform.brand` and `platform.email`), read by
 * `Queries\MailBrandingQuery`.
 *
 * Colours are `#RRGGBB`. Each foreground is black or white, whichever has
 * the higher WCAG contrast with its background (the DES-0002 rule for the
 * app's own tokens), so button and header text stays readable.
 */
final readonly class MailBranding
{
    /**
     * @param  string  $name  The brand name
     * @param  string|null  $logoUrl  Absolute URL of the logo; null shows the name instead
     * @param  string  $primaryColour  Header bar colour
     * @param  string  $accentColour  Button colour
     * @param  string  $fromName  The sender name
     * @param  string|null  $footerText  The footer line from the email settings
     */
    public function __construct(
        public string $name,
        public ?string $logoUrl,
        public string $primaryColour,
        public string $accentColour,
        public string $fromName,
        public ?string $footerText,
    ) {}

    public function primaryForeground(): string
    {
        return self::foregroundFor($this->primaryColour);
    }

    public function accentForeground(): string
    {
        return self::foregroundFor($this->accentColour);
    }

    /**
     * Black or white, whichever contrasts more with the `#RRGGBB` background.
     */
    public static function foregroundFor(string $background): string
    {
        $luminance = self::relativeLuminance($background);

        return ($luminance + 0.05) / 0.05 >= 1.05 / ($luminance + 0.05) ? '#000000' : '#FFFFFF';
    }

    /**
     * WCAG 2 relative luminance of a `#RRGGBB` colour.
     */
    private static function relativeLuminance(string $colour): float
    {
        $hex = ltrim($colour, '#');

        if (preg_match('/^[0-9A-Fa-f]{6}$/', $hex) !== 1) {
            return 0.0;
        }

        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
