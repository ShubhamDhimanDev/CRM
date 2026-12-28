/**
 * WCAG 2 contrast helpers for brand colours. They mirror
 * `App\Modules\Platform\Data\BrandTheme` on the server, so the warning an
 * admin sees while picking a colour matches the saved theme.
 */

/** A colour as the brand settings store it. */
export const HEX_COLOUR = /^#[0-9A-Fa-f]{6}$/;

/** The page backgrounds of the theme (`--background` in `app.css`). */
export const LIGHT_BACKGROUND = '#F5F5F7';
export const DARK_BACKGROUND = '#161618';

/** WCAG 2 AA minimum contrast for normal text. */
export const MIN_TEXT_CONTRAST = 4.5;

/** The `platform.brand` default primary colour (the starter palette). */
export const DEFAULT_PRIMARY_COLOUR = '#171717';

export function isHexColour(value: unknown): value is string {
    return typeof value === 'string' && HEX_COLOUR.test(value);
}

/** The relative luminance of a `#RRGGBB` colour, from 0 to 1. */
export function relativeLuminance(hex: string): number {
    const [red, green, blue] = [1, 3, 5].map((start) => {
        const channel = parseInt(hex.slice(start, start + 2), 16) / 255;

        return channel <= 0.04045
            ? channel / 12.92
            : ((channel + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
}

/** The contrast ratio of two `#RRGGBB` colours, from 1 to 21. */
export function contrastRatio(first: string, second: string): number {
    const [lighter, darker] = [
        relativeLuminance(first),
        relativeLuminance(second),
    ].sort((a, b) => b - a);

    return (lighter + 0.05) / (darker + 0.05);
}

/** Black or white, whichever is easier to read on the colour. */
export function foregroundFor(hex: string): string {
    return contrastRatio(hex, '#FFFFFF') >= contrastRatio(hex, '#000000')
        ? '#FFFFFF'
        : '#000000';
}

/**
 * A ratio as shown to people, for example `3.62:1`: cut (not rounded) to two
 * decimals like `BrandTheme::contrastWarnings()`, so a failing ratio never
 * reads as 4.5.
 */
export function formatRatio(ratio: number): string {
    return `${Math.floor(ratio * 100) / 100}:1`;
}
