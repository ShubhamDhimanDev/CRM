<?php

namespace App\Modules\Payments\Http\Requests;

use App\Modules\Payments\Actions\UndoRefund;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Why a refund is undone. The controller authorises.
 */
class UndoRefundRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:'.UndoRefund::REASON_MAX]];
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
