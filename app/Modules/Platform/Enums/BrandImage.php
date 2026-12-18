<?php

namespace App\Modules\Platform\Enums;

/**
 * The brand images an admin uploads (DES-0002 "Images"): the wide logo for
 * light and dark backgrounds, and the square icon the favicon, the
 * apple-touch icon and the PWA icons are generated from.
 */
enum BrandImage: string
{
    case Logo = 'logo';

    case LogoDark = 'logo_dark';

    case Icon = 'icon';

    /**
     * The `platform.brand` key holding the uploaded file's path.
     */
    public function settingKey(): string
    {
        return match ($this) {
            self::Logo => 'logo_path',
            self::LogoDark => 'logo_dark_path',
            self::Icon => 'icon_path',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Logo => 'Logo',
            self::LogoDark => 'Dark-mode logo',
            self::Icon => 'Icon',
        };
    }
}
