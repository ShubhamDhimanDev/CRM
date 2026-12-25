<?php

namespace App\Modules\Quotes\Database\Factories;

use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Quotes\Enums\QuoteStatus;
use App\Modules\Quotes\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Quotes for tests, without lines. Real rows are written by the Actions of
 * Quotes.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * @var class-string<Quote>
     */
    protected $model = Quote::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('Q-######'),
            'deal_id' => Deal::factory(),
            'contact_id' => fn (array $attributes): int => Deal::query()->whereKey($attributes['deal_id'])->sole()->contact_id,
            'status' => QuoteStatus::Draft,
            'currency' => 'AUD',
            'prices_include_tax' => true,
            'tax_rounding' => TaxRounding::PerDocument,
        ];
    }

    /**
     * On the deal, with its contact, owner and team.
     */
    public function forDeal(Deal $deal): static
    {
        return $this->state(fn (): array => ['deal_id' => $deal->id, 'contact_id' => $deal->contact_id, 'owner_id' => $deal->owner_id, 'team_id' => $deal->team_id]);
    }

    /**
     * With this total and no tax.
     */
    public function totalling(string $total): static
    {
        return $this->state(fn (): array => ['subtotal' => $total, 'net_total' => $total, 'total' => $total]);
    }

    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Sent, 'issue_date' => now()->format('Y-m-d'), 'valid_until' => now()->addDays(30)->format('Y-m-d'), 'sent_at' => now()]);
    }

    public function accepted(string $name = 'Test Customer'): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Accepted, 'issue_date' => now()->format('Y-m-d'), 'valid_until' => now()->addDays(30)->format('Y-m-d'), 'sent_at' => now()->subHour(), 'accepted_at' => now(), 'accepted_name' => $name]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => QuoteStatus::Cancelled, 'cancelled_at' => now()]);
    }
}
