<?php

namespace App\Modules\Pipelines\Database\Factories;

use App\Modules\Pipelines\Models\LostReason;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Lost reasons for tests and demo data. Real rows come from the
 * `lost_reasons` pack section and the admin page.
 *
 * @extends Factory<LostReason>
 */
class LostReasonFactory extends Factory
{
    /**
     * @var class-string<LostReason>
     */
    protected $model = LostReason::class;

    /**
     * Define the model's default state: an active reason without a note.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $label = rtrim(fake()->unique()->sentence(3), '.');

        return [
            'key' => Str::slug($label, '_'),
            'label' => $label,
            'requires_note' => false,
            'position' => 0,
            'archived_at' => null,
        ];
    }

    /**
     * Choosing it needs a note ("Other").
     */
    public function requiringNote(): static
    {
        return $this->state(fn (): array => ['requires_note' => true]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
