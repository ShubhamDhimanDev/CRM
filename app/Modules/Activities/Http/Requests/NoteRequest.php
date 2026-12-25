<?php

namespace App\Modules\Activities\Http\Requests;

use App\Modules\Activities\Actions\ManualEntryRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class NoteRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:'.ManualEntryRules::BODY_MAX]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['body.required' => __('Write the note.')];
    }
}
