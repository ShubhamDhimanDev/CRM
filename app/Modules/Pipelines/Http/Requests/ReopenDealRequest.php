<?php

namespace App\Modules\Pipelines\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reopening a lost deal: the open stage to put it in. The Action checks the
 * stage; the controller authorises.
 */
class ReopenDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['stage_id' => ['required', 'integer']];
    }
}
