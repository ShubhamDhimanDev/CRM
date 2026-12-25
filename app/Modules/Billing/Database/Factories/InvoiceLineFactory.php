<?php

namespace App\Modules\Billing\Database\Factories;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Invoice lines for tests: one unit at 100 without tax.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<InvoiceLine>
 */
class InvoiceLineFactory extends Factory
{
    /**
     * @var class-string<InvoiceLine>
     */
    protected $model = InvoiceLine::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'position' => 0,
            'description' => fake()->sentence(3),
            'quantity' => '1.0000',
            'unit_price' => '100.0000',
            'tax_rate_key' => 'exempt',
            'tax_name' => 'Exempt',
            'tax_percent' => '0.0000',
            'subtotal' => '100.0000',
            'discount' => '0.0000',
            'document_discount_share' => '0.0000',
            'net' => '100.0000',
            'tax' => '0.0000',
            'total' => '100.0000',
        ];
    }
}
