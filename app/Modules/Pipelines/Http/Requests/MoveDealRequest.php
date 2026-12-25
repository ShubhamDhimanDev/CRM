<?php

namespace App\Modules\Pipelines\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Moving a deal: the stage, or the pipeline with an optional stage. The
 * fields the new stage requires may come along (`value`, `custom_fields`),
 * so the missing-fields dialog fills them and moves the deal in one step.
 * The Actions check them; the controller authorises.
 */
class MoveDealRequest extends FormRequest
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
        $isPipelineMove = $this->routeIs('deals.pipeline');

        return [
            'pipeline_id' => $isPipelineMove ? ['required', 'integer'] : ['prohibited'],
            'stage_id' => [$isPipelineMove ? 'nullable' : 'required', 'integer'],
            'value' => ['nullable', 'string', 'max:30'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }

    public function stageId(): ?int
    {
        return $this->filled('stage_id') ? $this->integer('stage_id') : null;
    }

    /**
     * A value to set before the move; null leaves the deal's value.
     */
    public function value(): ?string
    {
        $value = $this->validated('value');

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function customFieldValues(): array
    {
        $values = $this->validated('custom_fields');

        return is_array($values) ? $values : [];
    }
}
