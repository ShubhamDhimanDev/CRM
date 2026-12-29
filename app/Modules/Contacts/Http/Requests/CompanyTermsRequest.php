<?php

namespace App\Modules\Contacts\Http\Requests;

use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The payment terms of a company. `SetCompanyTerms` checks the amount. The
 * controller authorises.
 */
class CompanyTermsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every field has to be there, so that a limit is never lifted by
     * leaving it out.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_due_days' => ['present', 'nullable', 'integer', 'between:0,'.PaymentTermsSettings::DUE_DAYS_MAX],
            'credit_limit' => ['present', 'nullable', 'string', 'max:30'],
            'is_on_hold' => ['required', 'boolean'],
            'hold_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function dueDays(): ?int
    {
        return $this->validated('payment_due_days') === null ? null : $this->integer('payment_due_days');
    }

    public function creditLimit(): ?string
    {
        $limit = $this->validated('credit_limit');

        return is_string($limit) ? $limit : null;
    }

    public function holdReason(): ?string
    {
        $reason = $this->validated('hold_reason');

        return is_string($reason) ? $reason : null;
    }
}
