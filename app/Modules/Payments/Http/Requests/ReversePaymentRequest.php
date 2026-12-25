<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Payments\Actions\ReversePayment;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a payment is undone. The controller authorises.
 */
class ReversePaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.ReversePayment::REASON_MAX]];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
