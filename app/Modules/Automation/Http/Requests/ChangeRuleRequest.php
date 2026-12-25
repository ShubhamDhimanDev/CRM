<?php

namespace App\Modules\Automation\Http\Requests;

use App\Modules\Automation\Enums\OffsetUnit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The waiting times and values of the steps of a rule. `ChangeAutomationRule`
 * takes only what may change, and `SaveAutomationRule` checks the parameters.
 */
class ChangeRuleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'steps' => ['required', 'array', 'list'],
            'steps.*.key' => ['required', 'string'],
            'steps.*.offset' => ['nullable', 'array'],
            'steps.*.offset.value' => ['required_with:steps.*.offset', 'integer', 'min:0'],
            'steps.*.offset.unit' => ['required_with:steps.*.offset', Rule::enum(OffsetUnit::class)],
            'steps.*.offset.at' => ['nullable', 'date_format:H:i'],
            'steps.*.offset.business_days' => ['boolean'],
            'steps.*.params' => ['array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'steps.*.offset.value.*' => __('Enter a whole number.'),
            'steps.*.offset.at.date_format' => __('Enter a time, such as 09:00.'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        $steps = [];

        foreach ($this->array('steps') as $index => $step) {
            if (is_array($step['offset'] ?? null)) {
                $step['offset']['value'] = $this->integer("steps.{$index}.offset.value");
                $step['offset']['business_days'] = $this->boolean("steps.{$index}.offset.business_days");
            }

            $steps[] = $step;
        }

        return $steps;
    }
}
