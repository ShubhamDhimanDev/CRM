<?php

namespace App\Modules\Pipelines\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A new order of pipelines or stages: every active id once. The Action
 * checks the ids belong. The route authorises `pipelines.pipeline.update`.
 */
class ReorderRequest extends FormRequest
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
            'order' => ['required', 'array', 'list', 'max:200'],
            'order.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        $ids = [];

        foreach ((array) $this->validated('order') as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }
}
