<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Billing\Actions\VoidCreditNote;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a credit note is voided. The controller authorises.
 */
class VoidCreditNoteRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.VoidCreditNote::REASON_MAX]];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
