<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Enums\BrandImage;
use App\Modules\Platform\Queries\BrandAssets;
use Illuminate\Support\Facades\DB;

/**
 * Removes a brand image, so the frontend falls back to its neutral mark and
 * the starter favicon files (DES-0002 "Branding delivery to the frontend").
 *
 * Removing the icon also removes the favicon and PWA icons generated from
 * it. The change goes through `UpdateSettings` (validated and audited); the
 * files no longer referred to are deleted after commit. The caller
 * authorises `platform.settings.update`.
 */
class RemoveBrandImage
{
    public function __construct(
        private readonly UpdateSettings $updateSettings,
        private readonly BrandAssets $brandAssets,
    ) {}

    /**
     * @return BrandSettings The brand settings as saved
     */
    public function handle(User $actor, BrandImage $image): BrandSettings
    {
        $values = [$image->settingKey() => null];

        if ($image === BrandImage::Icon) {
            $values = [...$values, 'favicon_path' => null, 'pwa_icon_paths' => []];
        }

        $previous = null;

        $saved = $this->updateSettings->handle($actor, BrandSettings::class, function (BrandSettings $current) use ($values, &$previous): array {
            $previous = $current;

            return $values;
        });

        /** @var BrandSettings $previous */
        $unreferenced = array_values(array_diff($previous->imagePaths(), $saved->imagePaths()));
        $disk = $this->brandAssets->disk();

        DB::afterCommit(fn (): bool => $disk->delete($unreferenced));

        return $saved;
    }
}
