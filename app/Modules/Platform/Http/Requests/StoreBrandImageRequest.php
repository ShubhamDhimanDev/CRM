<?php

namespace App\Modules\Platform\Http\Requests;

use App\Modules\Platform\Enums\BrandImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * A brand image upload (DES-0002 S8 and "Images"): PNG, WebP or JPEG only,
 * detected from the file's contents, at most 2 MB. SVG is refused because
 * an SVG can carry script. The square icon must be 512 to 2048 px; the upper
 * bound keeps the GD resize within memory.
 */
class StoreBrandImageRequest extends FormRequest
{
    public const int MAX_KILOBYTES = 2048;

    public const int ICON_MIN_SIZE = 512;

    public const int ICON_MAX_SIZE = 2048;

    /**
     * @var list<string>
     */
    public const array TYPES = ['png', 'webp', 'jpg', 'jpeg'];

    public function authorize(): bool
    {
        return $this->user()?->can('platform.settings.update') ?? false;
    }

    /**
     * @return array<string, list<File|string>>
     */
    public function rules(): array
    {
        $file = File::image()->types(self::TYPES)->max(self::MAX_KILOBYTES);

        if ($this->route('image') === BrandImage::Icon) {
            $file = $file->dimensions(
                Rule::dimensions()->ratio(1)->minWidth(self::ICON_MIN_SIZE)->maxWidth(self::ICON_MAX_SIZE),
            );
        }

        return [
            'file' => ['required', $file],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.dimensions' => __('The icon must be a square image from :min to :max pixels wide.', ['min' => self::ICON_MIN_SIZE, 'max' => self::ICON_MAX_SIZE]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $image = $this->route('image');

        return [
            'file' => $image instanceof BrandImage ? mb_strtolower($image->label()) : 'image',
        ];
    }
}
