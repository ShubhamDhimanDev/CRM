<?php

namespace App\Modules\Scheduling\Http\Requests\Concerns;

use App\Modules\Scheduling\Data\BookingDetails;

/**
 * The address and notes of a job in a form request.
 */
trait ReadsBookingDetails
{
    /**
     * @return array<string, list<string>>
     */
    private function detailRules(): array
    {
        return [
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:100'],
            'postcode' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function details(): BookingDetails
    {
        $text = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->trim()->toString() : null;

        return new BookingDetails($text('address_line1'), $text('address_line2'), $text('locality'), $text('postcode'), $text('notes'));
    }
}
