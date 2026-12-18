<?php

namespace App\Modules\Notifications\Queries;

use App\Modules\Notifications\Data\MailBranding;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Data\Settings\EmailSettings;
use Illuminate\Support\Facades\Storage;

/**
 * The current brand values for the branded mail layout, read from the
 * settings (never from `config()`, DES-0002 S6). Settings are memoised per
 * request and per queued job, so a worker uses the brand as it is when the
 * job runs.
 */
class MailBrandingQuery
{
    /**
     * The disk brand images live on when `filesystems.brand_disk` is not set (DES-0002 "Images").
     */
    public const string DEFAULT_BRAND_DISK = 'public';

    public function __construct(private readonly Settings $settings) {}

    public function current(): MailBranding
    {
        $brand = $this->settings->get(BrandSettings::class);
        $email = $this->settings->get(EmailSettings::class);

        return new MailBranding(
            name: $brand->name(),
            logoUrl: $this->imageUrl($brand->logo_path),
            primaryColour: $brand->primary_colour,
            accentColour: $brand->accent_colour,
            fromName: $email->fromNameFor($brand),
            footerText: $email->footer_text,
        );
    }

    /**
     * The absolute URL of a brand image, or null when none is set.
     */
    private function imageUrl(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $url = Storage::disk(config()->string('filesystems.brand_disk', self::DEFAULT_BRAND_DISK))->url($path);

        return url($url);
    }
}
