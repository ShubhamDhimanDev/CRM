<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

/**
 * A photo of a job: PNG, WebP or JPEG, detected from the contents, at most
 * 2 MB; the page makes photos of a phone smaller first. The limit in pixels
 * keeps drawing it again within memory. The controller authorises.
 */
class JobImageRequest extends FormRequest
{
    public const int MAX_KILOBYTES = 2048;

    public const int MAX_SIDE = 4096;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<File|string>>
     */
    public function rules(): array
    {
        return ['file' => [
            'required',
            File::image()->types(['png', 'webp', 'jpg', 'jpeg'])->max(self::MAX_KILOBYTES)
                ->dimensions(Rule::dimensions()->maxWidth(self::MAX_SIDE)->maxHeight(self::MAX_SIDE)),
        ]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.dimensions' => __('The image can be at most :max pixels wide and high.', ['max' => self::MAX_SIDE])];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => __('image')];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
