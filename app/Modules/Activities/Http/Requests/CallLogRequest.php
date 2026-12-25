<?php

namespace App\Modules\Activities\Http\Requests;

use App\Modules\Activities\Actions\LogCall;
use App\Modules\Activities\Actions\ManualEntryRules;
use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Enums\CallOutcome;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CallLogRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'direction' => ['required', Rule::enum(CallDirection::class)],
            'outcome' => ['required', Rule::enum(CallOutcome::class)],
            'duration_minutes' => ['nullable', 'integer', 'between:0,'.LogCall::DURATION_MAX_MINUTES],
            'occurred_at' => ['nullable', 'date'],
            'body' => ['nullable', 'string', 'max:'.ManualEntryRules::BODY_MAX],
        ];
    }
}
