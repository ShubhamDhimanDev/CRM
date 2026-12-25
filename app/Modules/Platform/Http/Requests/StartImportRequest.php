<?php

namespace App\Modules\Platform\Http\Requests;

use App\Modules\Platform\Actions\UploadImport;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The field of each column, by the column's position from 0, and the
 * options. `StartImport` checks them against the importer.
 */
class StartImportRequest extends FormRequest
{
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
            'mapping' => ['required', 'array', 'max:'.UploadImport::MAX_COLUMNS],
            'mapping.*' => ['nullable', 'string', 'max:100'],
            'options' => ['sometimes', 'array'],
        ];
    }
}
