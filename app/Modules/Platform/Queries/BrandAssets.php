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
