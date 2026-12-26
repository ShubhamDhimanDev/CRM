<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Automation\Contracts\Clock;
use App\Modules\Scheduling\Actions\SaveTechnicianBlock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * When a technician is away: whole days, or from one time to another, in the
 * install timezone. The route authorises `scheduling.technician.update`.
 */
class TechnicianBlockRequest extends FormRequest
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
            'all_day' => ['required', 'boolean'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'starts_time' => ['required_if_declined:all_day', 'nullable', 'date_format:H:i'],
            'ends_time' => ['required_if_declined:all_day', 'nullable', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:'.SaveTechnicianBlock::REASON_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'starts_on' => __('first day'),
            'ends_on' => __('last day'),
            'starts_time' => __('start time'),
            'ends_time' => __('end time'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ends_on.after_or_equal' => __('The last day cannot be before the first.')];
    }

    public function startsAt(Clock $clock): CarbonImmutable
    {
        return $clock->atLocalTime($this->string('starts_on')->toString(), $this->isAllDay() ? '00:00' : $this->string('starts_time')->toString());
    }

    public function endsAt(Clock $clock): CarbonImmutable
    {
        $day = $this->string('ends_on')->toString();

        return $this->isAllDay()
            ? $clock->startOfLocalDay($clock->addDays($day, 1))
            : $clock->atLocalTime($day, $this->string('ends_time')->toString());
    }

    public function reason(): ?string
    {
        return $this->filled('reason') ? $this->string('reason')->trim()->toString() : null;
    }

    private function isAllDay(): bool
    {
        return $this->boolean('all_day');
    }
}
