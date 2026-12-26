<?php

namespace App\Modules\Scheduling\Http\Requests;

use App\Modules\Scheduling\Http\Requests\Concerns\ReadsBookingDetails;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The address and notes of a booked job. The controller authorises.
 */
class BookingDetailsRequest extends FormRequest
{
    use ReadsBookingDetails;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->detailRules();
    }
}
