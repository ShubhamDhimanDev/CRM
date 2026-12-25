<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Actions\SendInvoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The optional message of the send dialog. The controller authorises.
 */
class SendInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['message' => ['nullable', 'string', 'max:'.SendInvoice::NOTE_MAX]];
    }

    public function message(): ?string
    {
        return $this->filled('message') ? $this->string('message')->toString() : null;
    }
}
