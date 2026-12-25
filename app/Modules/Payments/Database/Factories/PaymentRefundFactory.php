<?php

namespace App\Modules\Payments\Database\Factories;

use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Refunds for tests.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<PaymentRefund>
 */
class PaymentRefundFactory extends Factory
{
    /**
     * @var class-string<PaymentRefund>
     */
    protected $model = PaymentRefund::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory()->online(),
            'gateway' => 'testing',
            'external_id' => fn (): string => 'refund_'.Str::random(20),
            'amount' => '100.0000',
            'currency' => 'AUD',
            'detected_at' => now(),
        ];
    }
}
