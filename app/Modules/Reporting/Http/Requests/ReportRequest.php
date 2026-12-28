<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Reporting\Data\ReportPeriod;
use App\Modules\Reporting\Enums\PeriodChoice;
use App\Modules\Reporting\Queries\Reports;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The period of a report, in the address of its page and its exports.
 */
class ReportRequest extends FormRequest
{
    public function authorize(Reports $reports): bool
    {
        $user = $this->user();

        return $user !== null && $reports->isAllowed($user);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $day = [Rule::requiredIf($this->input('period') === PeriodChoice::Custom->value), 'nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'];

        return [
            'period' => ['sometimes', Rule::enum(PeriodChoice::class)],
            'from' => $day,
            'to' => [...$day, 'after_or_equal:from'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => __('Choose the first day.'),
            'to.required' => __('Choose the last day.'),
            'to.after_or_equal' => __('The last day cannot be before the first.'),
        ];
    }

    public function choice(): PeriodChoice
    {
        return $this->enum('period', PeriodChoice::class) ?? PeriodChoice::DEFAULT;
    }

    public function period(Clock $clock): ReportPeriod
    {
        return $this->choice()->period($clock, $this->validated('from'), $this->validated('to'));
    }
}
