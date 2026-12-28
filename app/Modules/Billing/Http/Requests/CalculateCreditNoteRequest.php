<?php

namespace App\Modules\Billing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The amounts of the credit note form while someone types them. The
 * controller authorises.
 */
class CalculateCreditNoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return CreditNoteRequest::amountRules();
    }

    /**
     * @return array<int, string>
     */
    public function amounts(): array
    {
        return CreditNoteRequest::amounts($this->validated('amounts'));
    }
}
