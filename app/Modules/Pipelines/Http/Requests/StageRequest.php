<?php

namespace App\Modules\Pipelines\Http\Requests;

use App\Modules\Pipelines\Actions\StageRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The stage add and edit forms: name, purpose and required fields; on add
 * also the type (only `open` is accepted by `CreateStage`). The Actions
 * check purposes and field keys. The route authorises
 * `pipelines.pipeline.update`.
 */
class StageRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:'.StageRules::NAME_MAX],
            'type' => ['sometimes', 'string', 'in:open,won,lost'],
            'purpose' => ['nullable', 'string', 'max:50'],
            'required_fields' => ['sometimes', 'array', 'list', 'max:50'],
            'required_fields.*' => ['string', 'max:70'],
        ];
    }

    public function purpose(): ?string
    {
        $purpose = $this->validated('purpose');

        return is_string($purpose) && $purpose !== '' ? $purpose : null;
    }

    /**
     * @return list<string>
     */
    public function requiredFields(): array
    {
        return array_values(array_filter((array) $this->validated('required_fields', []), is_string(...)));
    }
}
