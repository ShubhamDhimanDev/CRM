<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Actions\VoidInvoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Why an invoice is voided. The controller authorises.
 */
class VoidInvoiceRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.VoidInvoice::REASON_MAX]];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
