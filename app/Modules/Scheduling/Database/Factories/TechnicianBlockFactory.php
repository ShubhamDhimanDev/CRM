<?php

namespace App\Modules\Scheduling\Database\Factories;

use App\Models\User;
use App\Modules\Scheduling\Models\TechnicianBlock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TechnicianBlock>
 */
class TechnicianBlockFactory extends Factory
{
    /**
     * @var class-string<TechnicianBlock>
     */
    protected $model = TechnicianBlock::class;

    /**
     * Define the model's default state: a day off tomorrow.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'starts_at' => now()->addDay()->startOfDay(),
            'ends_at' => now()->addDays(2)->startOfDay(),
            'reason' => 'Leave',
        ];
    }

    public function between(CarbonInterface|string $start, CarbonInterface|string $end): static
    {
        return $this->state(fn (): array => ['starts_at' => $start, 'ends_at' => $end]);
    }
}
