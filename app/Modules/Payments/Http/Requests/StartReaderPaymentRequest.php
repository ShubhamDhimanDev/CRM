<?php

namespace App\Modules\Payments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of the card payment form. `StartReaderPayment` checks the
 * values. The controller authorises.
 */
class StartReaderPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string'],
            'reader' => ['required', 'string'],
        ];
    }
}
