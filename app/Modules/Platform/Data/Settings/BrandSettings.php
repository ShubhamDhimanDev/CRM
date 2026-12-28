<?php

namespace App\Modules\Platform\Data\Settings;

use App\Modules\Platform\Contracts\Concerns\ReadsSettingsValues;
use App\Modules\Platform\Contracts\SettingsGroup;

/**
 * Group `platform.brand` (DES-0002 "Phase 1 settings groups").
 *
 * Image paths are references to files on the brand disk under
 * `brand/<content-hash>.<ext>`; they are written by `StoreBrandImage`
 * (TASK-0022), never typed in by users. Colours are `#RRGGBB`.
 */
final class BrandSettings implements SettingsGroup
{
    use ReadsSettingsValues;

    public const int DISPLAY_NAME_MAX = 60;

    public const int PATH_MAX = 255;

    /**
     * The generated icon sizes in pixels: apple-touch 180, PWA 192 and 512.
     *
     * @var list<int>
     */
    public const array PWA_ICON_SIZES = [180, 192, 512];

    /**
     * The generated favicon size in pixels.
     */
    public const int FAVICON_SIZE = 48;

    public const string COLOUR_PATTERN = '/^#[0-9A-Fa-f]{6}$/D';

    public const string PATH_PATTERN = '/^brand\/[A-Za-z0-9_-]+\.(png|webp|jpg|jpeg)$/D';

    /**
     * The config key holding `APP_NAME` as it was before `ApplyBrandConfig`
     * replaced `app.name`; the Platform provider sets it while registering.
     */
    public const string FALLBACK_NAME_CONFIG_KEY = 'platform.fallback_app_name';

    /**
     * The name used when neither the brand nor `APP_NAME` has one.
     */
    private const string LAST_RESORT_NAME = 'CRM';

    /**
     * @param  string|null  $display_name  Null until set; `name()` then falls back to `APP_NAME`
     * @param  array<int, string>  $pwa_icon_paths  Generated icons keyed by size in pixels
     */
    public function __construct(
        public readonly ?string $display_name,
        public readonly ?string $logo_path,
        public readonly ?string $logo_dark_path,
        public readonly ?string $icon_path,
        public readonly ?string $favicon_path,
        public readonly array $pwa_icon_paths,
        public readonly string $primary_colour,
        public readonly ?string $primary_colour_dark,
        public readonly string $accent_colour,
    ) {}

    public static function group(): string
    {
        return 'platform.brand';
    }

    public static function defaults(): array
    {
        return [
            'display_name' => null,
            'logo_path' => null,
            'logo_dark_path' => null,
            'icon_path' => null,
            'favicon_path' => null,
            'pwa_icon_paths' => [],
            'primary_colour' => '#171717',
            'primary_colour_dark' => null,
            'accent_colour' => '#C5F56B',
        ];
    }

    public static function rules(): array
    {
        $path = ['nullable', 'string', 'max:'.self::PATH_MAX, 'regex:'.self::PATH_PATTERN];

        return [
            'display_name' => ['nullable', 'string', 'max:'.self::DISPLAY_NAME_MAX],
            'logo_path' => $path,
            'logo_dark_path' => $path,
            'icon_path' => $path,
            'favicon_path' => $path,
            'pwa_icon_paths' => ['array', 'array:'.implode(',', self::PWA_ICON_SIZES)],
            'pwa_icon_paths.*' => ['string', 'max:'.self::PATH_MAX, 'regex:'.self::PATH_PATTERN],
            'primary_colour' => ['required', 'string', 'regex:'.self::COLOUR_PATTERN],
            'primary_colour_dark' => ['nullable', 'string', 'regex:'.self::COLOUR_PATTERN],
            'accent_colour' => ['required', 'string', 'regex:'.self::COLOUR_PATTERN],
        ];
    }

    public static function fromArray(array $values): static
    {
        $values = [...self::defaults(), ...$values];
        $iconPaths = [];

        foreach (self::arrayValue($values['pwa_icon_paths']) as $size => $path) {
            if (in_array((int) $size, self::PWA_ICON_SIZES, true) && is_string($path) && $path !== '') {
                $iconPaths[(int) $size] = $path;
            }
        }

        return new self(
            display_name: self::nullableString($values['display_name']),
            logo_path: self::nullableString($values['logo_path']),
            logo_dark_path: self::nullableString($values['logo_dark_path']),
            icon_path: self::nullableString($values['icon_path']),
            favicon_path: self::nullableString($values['favicon_path']),
            pwa_icon_paths: $iconPaths,
            primary_colour: self::stringValue($values['primary_colour'], '#171717'),
            primary_colour_dark: self::nullableString($values['primary_colour_dark']),
            accent_colour: self::stringValue($values['accent_colour'], '#C5F56B'),
        );
    }

    public function toArray(): array
    {
        return [
            'display_name' => $this->display_name,
            'logo_path' => $this->logo_path,
            'logo_dark_path' => $this->logo_dark_path,
            'icon_path' => $this->icon_path,
            'favicon_path' => $this->favicon_path,
            'pwa_icon_paths' => $this->pwa_icon_paths,
            'primary_colour' => $this->primary_colour,
            'primary_colour_dark' => $this->primary_colour_dark,
            'accent_colour' => $this->accent_colour,
        ];
    }

    /**
     * The brand name shown everywhere: the display name, or `APP_NAME` from
     * `.env` until one is set (DES-0002 S6).
     */
    public function name(): string
    {
        if ($this->display_name !== null) {
            return $this->display_name;
        }

        $appName = config(self::FALLBACK_NAME_CONFIG_KEY);

        return is_string($appName) && $appName !== '' ? mb_substr($appName, 0, self::DISPLAY_NAME_MAX) : self::LAST_RESORT_NAME;
    }

    /**
     * The primary colour for dark mode: its own setting, else the light one.
     */
    public function primaryColourForDarkMode(): string
    {
        return $this->primary_colour_dark ?? $this->primary_colour;
    }

    /**
     * Every brand image path the settings refer to, uploaded or generated.
     *
     * @return list<string>
     */
    public function imagePaths(): array
    {
        $paths = [$this->logo_path, $this->logo_dark_path, $this->icon_path, $this->favicon_path, ...array_values($this->pwa_icon_paths)];

        return array_values(array_unique(array_filter($paths, fn (?string $path): bool => $path !== null)));
    }
}
