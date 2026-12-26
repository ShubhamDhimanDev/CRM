<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Scheduling\Http\Requests\Concerns\ReadsBookingDetails;

/**
 * A new job: who does it when, where, and what the technician should know.
 */
class BookingRequest extends BookingSlotRequest
{
    use ReadsBookingDetails;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [...parent::rules(), ...$this->detailRules()];
    }
}
