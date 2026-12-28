<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A technician: the user when adding one, a colour, the usual vehicle and whether they can be
 * booked. The route authorises `scheduling.technician.update`.
 */
class TechnicianRequest extends FormRequest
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
            'user_id' => $this->isMethod('post') ? ['required', 'integer'] : ['prohibited'],
            'colour' => ['nullable', 'hex_color', 'regex:/^#[0-9a-f]{6}$/i'],
            'vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where('is_active', true)],
            'is_active' => $this->isMethod('post') ? ['prohibited'] : ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['user_id.required' => __('Choose a user.'), 'vehicle_id.exists' => __('Choose a vehicle that is in use.')];
    }

    /**
     * @param  int|null  $current  Kept when the form says nothing about it
     */
    public function vehicleId(?int $current = null): ?int
    {
        if (! $this->has('vehicle_id')) {
            return $current;
        }

        return $this->filled('vehicle_id') ? $this->integer('vehicle_id') : null;
    }

    public function colour(): ?string
    {
        return $this->filled('colour') ? $this->string('colour')->lower()->toString() : null;
    }
}
