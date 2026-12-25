<?php

namespace App\Modules\Pipelines\Http\Requests;

use App\Modules\Pipelines\Actions\MarkDealLost;

/**
 * The won and lost dialogs: the final value for a won deal; the reason and
 * note for a lost one. The fields the closed stage requires may come along,
 * as with a move. The Actions check them; the controller authorises.
 */
class CloseDealRequest extends MoveDealRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isLost = $this->routeIs('deals.lost');

        return [
            'lost_reason_id' => $isLost ? ['required', 'integer'] : ['prohibited'],
            'lost_note' => $isLost ? ['nullable', 'string', 'max:'.MarkDealLost::NOTE_MAX] : ['prohibited'],
            'value' => [$isLost ? 'nullable' : 'required', 'string', 'max:30'],
            'custom_fields' => ['sometimes', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lost_reason_id.required' => __('Choose a reason.'),
            'value.required' => __('Enter the final value; 0 is allowed.'),
        ];
    }

    public function note(): ?string
    {
        $note = $this->validated('lost_note');

        return is_string($note) ? $note : null;
    }
}
