<?php

namespace App\Modules\Platform\Data;

use App\Modules\Platform\Data\Settings\BrandSettings;

/**
 * The brand colours as theme tokens (DES-0002 S7 "CSS variables").
 *
 * Builds the CSS custom properties that override the shadcn tokens in
 * `resources/css/app.css`, with black or white foregrounds picked for the
 * higher WCAG contrast, and the contrast warnings shown to admins.
 *
 * Every colour is checked against `#RRGGBB` again here (it already passed
 * the group's rules on save), so nothing but a hex colour ever reaches the
 * CSS rendered into the root view. A stored value that is not a hex colour
 * falls back to the group's default.
 *
 * While the primary colours are the defaults, the starter tokens stay in
 * place (they are the neutral starter palette in both themes); only the
 * accent tokens, which the starter does not have, are always emitted.
 */
final readonly class BrandTheme
{
    /**
     * The page backgrounds of the starter theme (`--background` in `app.css`).
     */
    public const string LIGHT_BACKGROUND = '#FFFFFF';

    public const string DARK_BACKGROUND = '#0A0A0A';

    /**
     * WCAG 2 AA minimum contrast for normal text.
     */
    public const float MIN_TEXT_CONTRAST = 4.5;

    private const string WHITE = '#FFFFFF';

    private const string BLACK = '#000000';

    public function __construct(private BrandSettings $brand) {}

    /**
     * The brand colours as upper-case `#RRGGBB`; a stored value that is not
     * a hex colour is replaced by the group's default.
     *
     * @return array{primary: string, primaryDark: string|null, accent: string}
     */
    public function colours(): array
    {
        $dark = $this->brand->primary_colour_dark;

        return [
            'primary' => self::hexOr($this->brand->primary_colour, self::defaultColour('primary_colour')),
            'primaryDark' => is_string($dark) && preg_match(BrandSettings::COLOUR_PATTERN, $dark) === 1 ? strtoupper($dark) : null,
            'accent' => self::hexOr($this->brand->accent_colour, self::defaultColour('accent_colour')),
        ];
    }

    /**
     * The CSS variables to set, per theme.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function variables(): array
    {
        $colours = $this->colours();
        $accent = $colours['accent'];
        $light = [];
        $dark = [];

        if ($this->hasCustomPrimary()) {
            $light = self::primaryVariables($colours['primary']);
        }

        if ($this->hasCustomPrimary() || $colours['primaryDark'] !== null) {
            $dark = self::primaryVariables($colours['primaryDark'] ?? $colours['primary']);
        }

        $light['--brand-accent'] = $accent;
        $light['--brand-accent-foreground'] = self::foregroundFor($accent);

        return ['light' => $light, 'dark' => $dark];
    }

    /**
     * The `<style id="brand-tokens">` contents. The selectors are more
     * specific than the ones in `app.css`, so they win in any load order.
     */
    public function css(): string
    {
        $variables = $this->variables();
        $css = self::rule('html:root', $variables['light']);

        if ($variables['dark'] !== []) {
            $css .= self::rule('html.dark:root', $variables['dark']);
        }

        return $css;
    }

    /**
     * Colours that are hard to read as text on the page background, for the
     * admin warning. The dark-mode primary is checked only when the dark
     * theme uses a brand colour, and the accent only on the light background
     * (one colour cannot reach 4.5:1 on both backgrounds).
     *
     * Ratios are cut (not rounded) to two decimals, as the admin form shows
     * them, so a failing ratio never reads as 4.5.
     *
     * @return list<array{key: string, theme: 'light'|'dark', colour: string, ratio: float}>
     */
    public function contrastWarnings(): array
    {
        $colours = $this->colours();
        $checks = [
            ['key' => 'primary_colour', 'theme' => 'light', 'colour' => $colours['primary'], 'background' => self::LIGHT_BACKGROUND],
            ['key' => 'accent_colour', 'theme' => 'light', 'colour' => $colours['accent'], 'background' => self::LIGHT_BACKGROUND],
        ];

        if ($this->variables()['dark'] !== []) {
            $checks[] = ['key' => 'primary_colour_dark', 'theme' => 'dark', 'colour' => $colours['primaryDark'] ?? $colours['primary'], 'background' => self::DARK_BACKGROUND];
        }

        $warnings = [];

        foreach ($checks as $check) {
            $ratio = self::contrastRatio($check['colour'], $check['background']);

            if ($ratio < self::MIN_TEXT_CONTRAST) {
                $warnings[] = ['key' => $check['key'], 'theme' => $check['theme'], 'colour' => $check['colour'], 'ratio' => floor($ratio * 100) / 100];
            }
        }

        return $warnings;
    }

    /**
     * Black or white, whichever has the higher contrast on the colour; the
     * better of the two always reaches at least 4.5:1.
     */
    public static function foregroundFor(string $hex): string
    {
        return self::contrastRatio($hex, self::WHITE) >= self::contrastRatio($hex, self::BLACK) ? self::WHITE : self::BLACK;
    }

    /**
     * The WCAG 2 contrast ratio of two `#RRGGBB` colours, from 1 to 21.
     */
    public static function contrastRatio(string $first, string $second): float
    {
        $lighter = max(self::relativeLuminance($first), self::relativeLuminance($second));
        $darker = min(self::relativeLuminance($first), self::relativeLuminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * The WCAG 2 relative luminance of a `#RRGGBB` colour, from 0 to 1.
     */
    public static function relativeLuminance(string $hex): float
    {
        $channels = array_map(
            function (string $pair): float {
                $channel = hexdec($pair) / 255;

                return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr(self::hexOr($hex, self::BLACK), 1), 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private function hasCustomPrimary(): bool
    {
        return $this->colours()['primary'] !== self::defaultColour('primary_colour');
    }

    /**
     * @return array<string, string>
     */
    private static function primaryVariables(string $colour): array
    {
        $foreground = self::foregroundFor($colour);

        return [
            '--primary' => $colour,
            '--primary-foreground' => $foreground,
            '--ring' => $colour,
            '--sidebar-primary' => $colour,
            '--sidebar-primary-foreground' => $foreground,
            '--chart-1' => $colour,
        ];
    }

    /**
     * @param  array<string, string>  $variables
     */
    private static function rule(string $selector, array $variables): string
    {
        $declarations = '';

        foreach ($variables as $name => $value) {
            $declarations .= $name.':'.$value.';';
        }

        return $selector.'{'.$declarations.'}';
    }

    /**
     * The colour as upper-case `#RRGGBB`, or the fallback when it is not one.
     */
    private static function hexOr(mixed $colour, string $fallback): string
    {
        return is_string($colour) && preg_match(BrandSettings::COLOUR_PATTERN, $colour) === 1 ? strtoupper($colour) : $fallback;
    }

    private static function defaultColour(string $key): string
    {
        $colour = BrandSettings::defaults()[$key];

        return is_string($colour) ? strtoupper($colour) : self::BLACK;
    }
}
