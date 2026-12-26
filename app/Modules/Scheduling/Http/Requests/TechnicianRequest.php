<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A technician: the user when adding one, a colour and whether they can be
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
            'is_active' => $this->isMethod('post') ? ['prohibited'] : ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['user_id.required' => __('Choose a user.')];
    }

    public function colour(): ?string
    {
        return $this->filled('colour') ? $this->string('colour')->lower()->toString() : null;
    }
}
