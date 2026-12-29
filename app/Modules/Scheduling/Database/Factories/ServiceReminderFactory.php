<?php

namespace App\Modules\Scheduling\Database\Factories;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Scheduling\Data\ServicedVehicle;
use App\Modules\Scheduling\Enums\ServiceReminderStatus;
use App\Modules\Scheduling\Models\ServiceReminder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Service reminders for tests, written past the rules.
 *
 * @extends Factory<ServiceReminder>
 */
class ServiceReminderFactory extends Factory
{
    /**
     * @var class-string<ServiceReminder>
     */
    protected $model = ServiceReminder::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'label' => fn (): string => strtoupper(fake()->unique()->bothify('???###')),
            'vehicle_key' => fn (array $attributes): ?string => ServicedVehicle::keyOf($attributes['label']),
            'due_on' => now()->addMonths(6)->toDateString(),
            'status' => ServiceReminderStatus::Open,
        ];
    }
}
