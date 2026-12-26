<?php

namespace App\Modules\Scheduling\Database\Factories;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Scheduling\Enums\BookingStatus;
use App\Modules\Scheduling\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bookings for tests, written past the rules. Real rows are written by the
 * Actions of Scheduling. `local_date` is the UTC day unless given.
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * @var class-string<Booking>
     */
    protected $model = Booking::class;

    /**
     * Define the model's default state: two hours tomorrow at ten.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'contact_id' => fn (array $attributes): int => Deal::query()->whereKey($attributes['deal_id'])->sole()->contact_id,
            'technician_id' => User::factory(),
            'status' => BookingStatus::Scheduled,
            'starts_at' => CarbonImmutable::tomorrow('UTC')->setTime(10, 0),
            'ends_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['starts_at'])->addHours(2),
            'local_date' => fn (array $attributes): string => CarbonImmutable::parse($attributes['starts_at'])->toDateString(),
        ];
    }

    /**
     * On the deal, with its contact, owner and team.
     */
    public function forDeal(Deal $deal): static
    {
        return $this->state(fn (): array => ['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'owner_id' => $deal->owner_id, 'team_id' => $deal->team_id]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => BookingStatus::Completed, 'completed_at' => now()]);
    }

    public function cancelled(?string $reason = null): static
    {
        return $this->state(fn (): array => ['status' => BookingStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
    }
}
