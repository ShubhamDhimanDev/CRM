<?php

namespace App\Modules\Payments\Database\Factories;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Checkouts for tests.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<PaymentCheckout>
 */
class PaymentCheckoutFactory extends Factory
{
    /**
     * @var class-string<PaymentCheckout>
     */
    protected $model = PaymentCheckout::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->issued(),
            'gateway' => 'testing',
            'external_id' => fn (): string => 'checkout_'.Str::random(20),
            'amount' => '100.0000',
            'currency' => 'AUD',
            'status' => CheckoutStatus::Open,
            'expires_at' => now()->addDay(),
        ];
    }

    /**
     * Before the gateway answered.
     */
    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => CheckoutStatus::Pending, 'external_id' => null]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => CheckoutStatus::Completed]);
    }
}
