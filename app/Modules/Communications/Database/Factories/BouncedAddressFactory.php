<?php

namespace App\Modules\Communications\Database\Factories;

use App\Modules\Communications\Models\BouncedAddress;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Addresses that take no email, for tests. Real rows are written by
 * `Actions\RecordEmailBounce`.
 *
 * @extends Factory<BouncedAddress>
 */
class BouncedAddressFactory extends Factory
{
    /**
     * @var class-string<BouncedAddress>
     */
    protected $model = BouncedAddress::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['email' => fake()->unique()->safeEmail(), 'reason' => 'The mailbox does not exist.'];
    }
}
