<?php

namespace App\Modules\Platform\Actions;

use App\Models\User;
use App\Modules\Platform\Data\Settings\BrandSettings;
use App\Modules\Platform\Enums\BrandImage;
use App\Modules\Platform\Queries\BrandAssets;
use GdImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Stores an uploaded brand image and points `platform.brand` at it (DES-0002
 * "Images").
 *
 * The file is saved on the brand disk as `brand/<sha256>.<ext>`, so its URL
 * changes whenever its contents do and can be cached as immutable. For the
 * square icon it also generates, with GD, the 48 px favicon and the 180 px
 * (apple-touch), 192 px and 512 px PWA icons as PNGs.
 *
 * The settings change goes through `UpdateSettings`, so it is validated and
 * audited like any other settings write. Files the change no longer refers
 * to are deleted after commit; files written for a change that fails are
 * deleted straight away.
 *
 * The caller validates the upload (PNG, WebP or JPEG, at most 2 MB; the icon
 * square, 512 to 2048 px) and authorises `platform.settings.update`.
 */
class StoreBrandImage
{
    public function __construct(
        private readonly UpdateSettings $updateSettings,
        private readonly BrandAssets $brandAssets,
    ) {}

    /**
     * @return BrandSettings The brand settings as saved
     *
     * @throws ValidationException keyed `file` when the icon cannot be read as an image
     */
    public function handle(User $actor, BrandImage $image, UploadedFile $file): BrandSettings
    {
        $disk = $this->brandAssets->disk();
        $contents = $file->getContent();
        $written = [];

        try {
            $values = [$image->settingKey() => $this->put($disk, $contents, self::extensionOf($file), $written)];

            if ($image === BrandImage::Icon) {
                $values = [...$values, ...$this->generateIcons($disk, $contents, $written)];
            }

            $previous = null;

            $saved = $this->updateSettings->handle($actor, BrandSettings::class, function (BrandSettings $current) use ($values, &$previous): array {
                $previous = $current;

                return $values;
            });
        } catch (Throwable $exception) {
            $disk->delete($written);

            throw $exception;
        }

        /** @var BrandSettings $previous */
        $unreferenced = array_values(array_diff($previous->imagePaths(), $saved->imagePaths()));

        DB::afterCommit(fn (): bool => $disk->delete($unreferenced));

        return $saved;
    }

    /**
     * The favicon and PWA icon paths, generated from the square icon.
     *
     * @param  list<string>  $written
     * @return array{favicon_path: string, pwa_icon_paths: array<int, string>}
     */
    private function generateIcons(FilesystemAdapter $disk, string $contents, array &$written): array
    {
        $source = @imagecreatefromstring($contents);

        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages(['file' => __('The icon could not be read as an image.')]);
        }

        $pwaIconPaths = [];

        foreach (BrandSettings::PWA_ICON_SIZES as $size) {
            $pwaIconPaths[$size] = $this->put($disk, self::squarePng($source, $size), 'png', $written);
        }

        return [
            'favicon_path' => $this->put($disk, self::squarePng($source, BrandSettings::FAVICON_SIZE), 'png', $written),
            'pwa_icon_paths' => $pwaIconPaths,
        ];
    }

    /**
     * Saves the contents under their hash unless that file already exists,
     * and returns the path.
     *
     * @param  list<string>  $written  Paths this call created, for clean-up on failure
     */
    private function put(FilesystemAdapter $disk, string $contents, string $extension, array &$written): string
    {
        $path = 'brand/'.hash('sha256', $contents).'.'.$extension;

        if ($disk->exists($path)) {
            return $path;
        }

        if (! $disk->put($path, $contents, ['visibility' => 'public'])) {
            throw new RuntimeException("The brand image [{$path}] could not be stored.");
        }

        $written[] = $path;

        return $path;
    }

    /**
     * The extension for the file's detected type (never the client's name).
     */
    private static function extensionOf(UploadedFile $file): string
    {
        return match ($file->getMimeType()) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/jpeg' => 'jpg',
            default => throw ValidationException::withMessages(['file' => __('The image must be a PNG, WebP or JPEG file.')]),
        };
    }

    /**
     * The square image resized to the given size, as PNG bytes with
     * transparency kept.
     *
     * @param  int<1, max>  $size
     */
    private static function squarePng(GdImage $source, int $size): string
    {
        $canvas = imagecreatetruecolor($size, $size);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('The icon could not be resized.');
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $size, $size, imagesx($source), imagesy($source));

        ob_start();
        imagepng($canvas);

        return (string) ob_get_clean();
    }
}
