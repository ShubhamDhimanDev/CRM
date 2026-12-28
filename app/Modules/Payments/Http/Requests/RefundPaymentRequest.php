<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Payments\Data\RefundEntry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of the refund form. `RefundPayment` checks the values. The
 * controller authorises.
 */
class RefundPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string'],
            'method' => ['required', 'string'],
            'date' => ['nullable', 'string'],
            'reference' => ['nullable', 'string'],
        ];
    }

    public function entry(): RefundEntry
    {
        return new RefundEntry(
            amount: $this->string('amount')->toString(),
            method: $this->string('method')->toString(),
            date: $this->filled('date') ? $this->string('date')->toString() : null,
            reference: $this->filled('reference') ? $this->string('reference')->toString() : null,
        );
    }
}
