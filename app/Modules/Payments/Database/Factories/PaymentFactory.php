<?php

namespace App\Modules\Payments\Database\Factories;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Payments for tests. They do not change the invoice's balance; the Actions
 * of Payments do.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @var class-string<Payment>
     */
    protected $model = Payment::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory()->issued(),
            'method' => PaymentMethod::BankTransfer,
            'amount' => '100.0000',
            'currency' => 'AUD',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ];
    }

    public function online(string $gateway = 'testing'): static
    {
        return $this->state(fn (): array => ['method' => PaymentMethod::Online, 'gateway' => $gateway, 'external_id' => 'payment_'.Str::random(20)]);
    }

    public function reversed(string $reason = 'Test'): static
    {
        return $this->state(fn (): array => ['status' => PaymentStatus::Reversed, 'reversed_at' => now(), 'reverse_reason' => $reason]);
    }
}
