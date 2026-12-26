<?php

namespace App\Modules\Scheduling\Data;

/**
 * Where a job is and what the technician should know.
 */
final readonly class BookingDetails
{
    public function __construct(
        public ?string $addressLine1 = null,
        public ?string $addressLine2 = null,
        public ?string $locality = null,
        public ?string $postcode = null,
        public ?string $notes = null,
    ) {}

    /**
     * @return array<string, string|null> The columns of a booking
     */
    public function columns(): array
    {
        return [
            'address_line1' => $this->addressLine1,
            'address_line2' => $this->addressLine2,
            'locality' => $this->locality,
            'postcode' => $this->postcode,
            'notes' => $this->notes,
        ];
    }
}
