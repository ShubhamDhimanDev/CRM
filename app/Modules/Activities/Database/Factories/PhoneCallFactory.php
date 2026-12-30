<?php

namespace App\Modules\Activities\Database\Factories;

use App\Modules\Activities\Enums\CallDirection;
use App\Modules\Activities\Models\PhoneCall;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Incoming calls that still ring, for tests.
 *
 * @extends Factory<PhoneCall>
 */
class PhoneCallFactory extends Factory
{
    /**
     * @var class-string<PhoneCall>
     */
    protected $model = PhoneCall::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider' => 'twilio',
            'external_id' => 'CA'.fake()->unique()->regexify('[0-9a-f]{32}'),
            'direction' => CallDirection::Inbound,
            'phone' => '+61491570156',
            'started_at' => now(),
        ];
    }
}
