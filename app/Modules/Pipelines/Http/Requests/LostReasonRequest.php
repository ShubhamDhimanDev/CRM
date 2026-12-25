<?php

namespace App\Modules\Pipelines\Http\Requests;

use App\Modules\Pipelines\Actions\LostReasonRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The lost-reason add and edit forms: the label and whether choosing it
 * needs a note. The route authorises `pipelines.pipeline.update`.
 */
class LostReasonRequest extends FormRequest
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
            'label' => ['required', 'string', 'max:'.LostReasonRules::LABEL_MAX],
            'requires_note' => ['required', 'boolean'],
        ];
    }
}
