<?php

namespace App\Modules\Scheduling\Http\Requests;

/**
 * The drawn signature of a customer and their name. The controller
 * authorises.
 */
class SignJobRequest extends JobImageRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:150'], ...parent::rules()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'file.required' => __('The customer has to sign first.')];
    }
}
