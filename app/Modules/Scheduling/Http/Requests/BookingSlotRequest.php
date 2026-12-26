<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Scheduling\Data\BookingSlot;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The technician and time of a job that is moved. `ReserveSlot` checks that
 * it is free; the controller authorises.
 */
class BookingSlotRequest extends FormRequest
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
            'technician_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'window' => ['required', 'date_format:H:i'],
            'windows' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'technician_id.required' => __('Choose a technician.'),
            'date.required' => __('Choose a time.'),
            'window.required' => __('Choose a time.'),
        ];
    }

    public function slot(): BookingSlot
    {
        return new BookingSlot(
            technicianId: $this->integer('technician_id'),
            date: $this->string('date')->toString(),
            firstWindow: $this->string('window')->toString(),
            windows: $this->integer('windows'),
        );
    }
}
