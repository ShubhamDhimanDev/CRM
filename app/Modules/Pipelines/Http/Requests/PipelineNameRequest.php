<?php

namespace App\Modules\Pipelines\Http\Requests;

use App\Modules\Pipelines\Actions\StageRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The pipeline create and rename forms: a name. The route authorises
 * `pipelines.pipeline.update`.
 */
class PipelineNameRequest extends FormRequest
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
        return ['name' => ['required', 'string', 'max:'.StageRules::NAME_MAX]];
    }
}
