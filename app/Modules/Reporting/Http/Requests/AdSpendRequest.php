<?php

namespace App\Modules\Reporting\Http\Requests;

use App\Modules\Reporting\Data\AdSpendData;
use App\Modules\Reporting\Models\AdSpend;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The shape of the ad spend form. `SaveAdSpend` checks the values.
 */
class AdSpendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(AdSpend::UPDATE_PERMISSION) === true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'first_day' => ['required', 'date_format:Y-m-d'],
            'last_day' => ['required', 'date_format:Y-m-d'],
            'channel' => ['required', 'string'],
            'campaign' => ['nullable', 'string'],
            'amount' => ['required', 'string'],
            'note' => ['nullable', 'string'],
        ];
    }

    public function toData(): AdSpendData
    {
        $text = fn (string $key): ?string => is_string($value = $this->validated($key)) ? $value : null;

        return new AdSpendData(
            firstDay: (string) $text('first_day'),
            lastDay: (string) $text('last_day'),
            channel: (string) $text('channel'),
            campaign: $text('campaign'),
            amount: (string) $text('amount'),
            note: $text('note'),
        );
    }
}
