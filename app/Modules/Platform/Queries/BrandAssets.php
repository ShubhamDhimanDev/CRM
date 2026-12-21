<?php

namespace App\Modules\Platform\Queries;

use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\BrandTheme;
use App\Modules\Platform\Data\Settings\BrandSettings;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Filesystem\FilesystemAdapter;
use RuntimeException;

/**
 * The brand as the frontend sees it (DES-0002 "Branding delivery to the
 * frontend"): the name, public image URLs on the brand disk, the colours
 * and the theme CSS, shared with every Inertia page and rendered into the
 * root view.
 */
final readonly class BrandAssets
{
    /**
     * The disk used when `filesystems.brand_disk` is not set.
     */
    public const string DEFAULT_DISK = 'public';

    /**
     * What browsers need to offer the install: a home screen icon and a
     * start screen icon.
     *
     * @var list<int>
     */
    private const array MANIFEST_ICON_SIZES = [192, 512];

    /**
     * Longer names are cut off under a home screen icon.
     */
    private const int SHORT_NAME_MAX = 12;

    public function __construct(
        private Settings $settings,
        private FilesystemFactory $filesystems,
    ) {}

    /**
     * The shared `brand` prop. Image URLs are null when nothing is uploaded;
     * the frontend then shows its neutral fallback mark and the root view
     * the starter favicon files.
     *
     * @return array{name: string, logoUrl: string|null, logoDarkUrl: string|null, iconUrl: string|null, faviconUrl: string|null, appleTouchIconUrl: string|null, colours: array{primary: string, primaryDark: string|null, accent: string}, themeCss: string}
     */
    public function props(): array
    {
        $brand = $this->settings->get(BrandSettings::class);
        $theme = new BrandTheme($brand);

        return [
            'name' => $brand->name(),
            'logoUrl' => $this->url($brand->logo_path),
            'logoDarkUrl' => $this->url($brand->logo_dark_path),
            'iconUrl' => $this->url($brand->pwa_icon_paths[192] ?? $brand->icon_path),
            'faviconUrl' => $this->url($brand->favicon_path),
            'appleTouchIconUrl' => $this->url($brand->pwa_icon_paths[180] ?? null),
            'colours' => $theme->colours(),
            'themeCss' => $theme->css(),
        ];
    }

    /**
     * The web app manifest (DES-0002 "PWA manifest"). Until an icon is
     * uploaded it names the neutral icons in `public/`. Only those are
     * `maskable`: a phone cuts the corners off a maskable icon, and an
     * uploaded icon may reach its edges.
     *
     * @return array{id: string, name: string, short_name: string, start_url: string, scope: string, display: string, theme_color: string, background_color: string, icons: list<array{src: string, sizes: string, type: string, purpose: string}>}
     */
    public function manifest(): array
    {
        $brand = $this->settings->get(BrandSettings::class);
        $icons = [];

        foreach (self::MANIFEST_ICON_SIZES as $size) {
            $uploaded = $this->url($brand->pwa_icon_paths[$size] ?? null);

            $icons[] = [
                'src' => $uploaded ?? "/app-icon-{$size}.png",
                'sizes' => "{$size}x{$size}",
                'type' => 'image/png',
                'purpose' => $uploaded === null ? 'any maskable' : 'any',
            ];
        }

        return [
            'id' => '/',
            'name' => $brand->name(),
            'short_name' => trim(mb_substr($brand->name(), 0, self::SHORT_NAME_MAX)),
            'start_url' => route('dashboard', absolute: false),
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => (new BrandTheme($brand))->colours()['primary'],
            'background_color' => BrandTheme::LIGHT_BACKGROUND,
            'icons' => $icons,
        ];
    }

    /**
     * The public URL of a file on the brand disk.
     */
    public function url(?string $path): ?string
    {
        return $path === null ? null : $this->disk()->url($path);
    }

    /**
     * The disk named by `filesystems.brand_disk` (default `public`); it must
     * be able to give files a public URL.
     */
    public function disk(): FilesystemAdapter
    {
        $name = config('filesystems.brand_disk');
        $disk = $this->filesystems->disk(is_string($name) && $name !== '' ? $name : self::DEFAULT_DISK);

        if (! $disk instanceof FilesystemAdapter) {
            throw new RuntimeException('The brand disk must be a filesystem disk that can give files a public URL.');
        }

        return $disk;
    }
}
