<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Payments\Data\PaymentEntry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of the payment form. `RecordManualPayment` checks the values. The
 * controller authorises.
 */
class RecordPaymentRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string'],
            'method' => ['required', 'string'],
            'date' => ['required', 'string'],
            'reference' => ['nullable', 'string'],
            'note' => ['nullable', 'string'],
            'send_receipt' => ['required', 'boolean'],
        ];
    }

    public function entry(): PaymentEntry
    {
        return new PaymentEntry(
            amount: $this->string('amount')->toString(),
            method: $this->string('method')->toString(),
            date: $this->string('date')->toString(),
            reference: $this->filled('reference') ? $this->string('reference')->toString() : null,
            note: $this->filled('note') ? $this->string('note')->toString() : null,
            sendReceipt: $this->boolean('send_receipt'),
        );
    }
}
