<?php

namespace App\Modules\Scheduling\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * When something of a customer is due for service. `SaveServiceReminder`
 * checks the values; the controller authorises.
 */
class ServiceReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'due_on' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'],
            // Only a new one says what it is about.
            'company_asset_id' => ['nullable', 'integer'],
            'vehicle' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['due_on' => __('day')];
    }
}
