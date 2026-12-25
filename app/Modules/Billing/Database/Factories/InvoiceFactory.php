<?php

namespace App\Modules\Billing\Database\Factories;

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\TaxRounding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invoices for tests, without lines. Real rows are written by the Actions of
 * Billing.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @var class-string<Invoice>
     */
    protected $model = Invoice::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'deal_id' => Deal::factory(),
            'contact_id' => fn (array $attributes): int => Deal::query()->whereKey($attributes['deal_id'])->sole()->contact_id,
            'status' => InvoiceStatus::Draft,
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
     * With this total, no tax and nothing paid.
     */
    public function totalling(string $total): static
    {
        return $this->state(fn (): array => ['subtotal' => $total, 'net_total' => $total, 'total' => $total, 'balance_due' => $total]);
    }

    /**
     * The automatic invoice of its deal (DES-0011 V3).
     */
    public function automatic(): static
    {
        return $this->state(fn (): array => ['origin' => 'billing.trigger', 'origin_ref' => fn (array $attributes): string => 'deal:'.$attributes['deal_id']]);
    }

    public function issued(int $dueInDays = 14): static
    {
        return $this->state(fn (): array => ['status' => InvoiceStatus::Issued, 'number' => fake()->unique()->numerify('INV-######'), 'issue_date' => now()->format('Y-m-d'), 'due_date' => now()->addDays($dueInDays)->format('Y-m-d'), 'title' => 'Invoice', 'issued_at' => now()]);
    }

    /**
     * Use after `issued()`.
     */
    public function sent(): static
    {
        return $this->state(fn (): array => ['status' => InvoiceStatus::Sent, 'sent_at' => now()]);
    }

    /**
     * Use after `issued()`.
     */
    public function void(string $reason = 'Test'): static
    {
        return $this->state(fn (): array => ['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason]);
    }

    public function discarded(): static
    {
        return $this->state(fn (): array => ['status' => InvoiceStatus::Discarded]);
    }
}
