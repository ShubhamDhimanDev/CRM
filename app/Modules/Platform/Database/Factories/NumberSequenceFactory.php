<?php

namespace App\Modules\Platform\Database\Factories;

use App\Modules\Platform\Enums\ResetPeriod;
use App\Modules\Platform\Models\NumberSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Number sequences for tests. Real rows are made by packs and the numbering
 * service.
 *
 * @extends Factory<NumberSequence>
 */
class NumberSequenceFactory extends Factory
{
    /**
     * @var class-string<NumberSequence>
     */
    protected $model = NumberSequence::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'testing.'.fake()->unique()->lexify('????????'),
            'pattern' => 'T-{SEQ:5}',
            'next_number' => 1,
            'reset_period' => ResetPeriod::Never,
        ];
    }

    /**
     * Starts again every year; `$period` is the year the counter is in.
     */
    public function yearly(string $period): static
    {
        return $this->state(fn (): array => ['reset_period' => ResetPeriod::Yearly, 'current_period' => $period]);
    }
}
