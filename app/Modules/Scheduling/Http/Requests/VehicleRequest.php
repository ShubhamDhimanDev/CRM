<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * A vehicle. The route authorises `scheduling.technician.update`.
 */
class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string|Unique>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('vehicles', 'name')->ignore($this->route('vehicle'))],
            'registration' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function registration(): ?string
    {
        return $this->filled('registration') ? $this->string('registration')->trim()->toString() : null;
    }
}
