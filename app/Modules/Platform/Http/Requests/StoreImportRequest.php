<?php

namespace App\Modules\Platform\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * An uploaded CSV file and what it holds. The controller authorises the
 * importer; `UploadImport` checks the contents.
 */
class StoreImportRequest extends FormRequest
{
    public const int MAX_KILOBYTES = 20480;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'importer' => ['required', 'string', 'max:100'],
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:'.self::MAX_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.max' => __('The file can be at most :max MB.', ['max' => intdiv(self::MAX_KILOBYTES, 1024)]),
            'file.uploaded' => __('The file could not be uploaded. It may be larger than the server allows.'),
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return $file;
    }
}
