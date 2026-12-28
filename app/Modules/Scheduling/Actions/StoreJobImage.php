<?php

namespace App\Modules\Scheduling\Actions;

use App\Modules\Platform\Actions\StoreDocument;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Keeps an image of a job on the private disk, under a name nobody can guess
 * (DES-0022). It is drawn again, which leaves out what phones hide in a photo,
 * such as the place it was taken, and anything that is no image. A controller
 * that authorised the reader streams it.
 *
 * The caller validates the type, the size of the file and the size in pixels.
 */
class StoreJobImage
{
    /**
     * The longest side in pixels.
     */
    public const int PHOTO_SIDE = 1600;

    public const int THUMBNAIL_SIDE = 400;

    public const int SIGNATURE_SIDE = 1000;

    private const int JPEG_QUALITY = 82;

    /**
     * @return array{path: string, thumbnail_path: string, width: int, height: int}
     *
     * @throws ValidationException keyed `file` when it cannot be read as an image
     */
    public function photo(int $bookingId, UploadedFile $file): array
    {
        $photo = $this->upright($this->fitted($this->read($file), self::PHOTO_SIDE), $file);
        $name = Str::uuid()->toString();
        $path = $this->put($bookingId, "{$name}.jpg", $this->jpeg($photo));

        return [
            'path' => $path,
            'thumbnail_path' => $this->put($bookingId, "{$name}-small.jpg", $this->jpeg($this->fitted($photo, self::THUMBNAIL_SIDE))),
            'width' => imagesx($photo),
            'height' => imagesy($photo),
        ];
    }

    /**
     * @return string The path
     *
     * @throws ValidationException keyed `file` when it cannot be read as an image
     */
    public function signature(int $bookingId, UploadedFile $file): string
    {
        $signature = $this->fitted($this->read($file), self::SIGNATURE_SIDE);

        return $this->put($bookingId, 'signature-'.Str::uuid()->toString().'.png', $this->bytes(fn (): bool => imagepng($signature)));
    }

    private function read(UploadedFile $file): GdImage
    {
        $image = @imagecreatefromstring($file->getContent());

        return $image instanceof GdImage ? $image : throw ValidationException::withMessages(['file' => __('The file could not be read as an image.')]);
    }

    /**
     * A copy on white, never larger than the original.
     */
    private function fitted(GdImage $source, int $longestSide): GdImage
    {
        $scale = min(1, $longestSide / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $scale));
        $height = max(1, (int) round(imagesy($source) * $scale));
        $canvas = imagecreatetruecolor($width, $height);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException('The image could not be resized.');
        }

        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));

        return $canvas;
    }

    /**
     * Cameras save a photo as the sensor sees it and note how it was held.
     */
    private function upright(GdImage $photo, UploadedFile $file): GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $photo;
        }

        $exif = @exif_read_data($file->getPathname());
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };
        $turned = $angle === 0 ? $photo : imagerotate($photo, $angle, 0);

        if (! $turned instanceof GdImage) {
            return $photo;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($turned, IMG_FLIP_HORIZONTAL);
        }

        return $turned;
    }

    private function jpeg(GdImage $image): string
    {
        return $this->bytes(fn (): bool => imagejpeg($image, null, self::JPEG_QUALITY));
    }

    /**
     * @param  callable(): bool  $write
     */
    private function bytes(callable $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }

    private function put(int $bookingId, string $name, string $contents): string
    {
        $path = "bookings/{$bookingId}/{$name}";

        if ($contents === '' || ! Storage::disk(StoreDocument::DISK)->put($path, $contents)) {
            throw new RuntimeException("The image [{$path}] could not be stored.");
        }

        return $path;
    }
}
