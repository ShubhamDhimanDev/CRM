<?php

namespace App\Modules\Billing\Database\Factories;

use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Credit notes over 10.00 with 0.91 tax for tests, without lines. They do not
 * change the invoice; `Actions\IssueCreditNote` does.
 *
 * Writing an amount needs the install currency (`platform.regional.currency`),
 * so set it in the test first.
 *
 * @extends Factory<CreditNote>
 */
class CreditNoteFactory extends Factory
{
    /**
     * @var class-string<CreditNote>
     */
    protected $model = CreditNote::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ofInvoice = fn (string $column) => fn (array $attributes): mixed => Invoice::query()->whereKey($attributes['invoice_id'])->sole()->getAttribute($column);

        return [
            'number' => fn (): string => fake()->unique()->numerify('CN-######'),
            'invoice_id' => Invoice::factory()->issued(),
            'contact_id' => $ofInvoice('contact_id'),
            'owner_id' => $ofInvoice('owner_id'),
            'team_id' => $ofInvoice('team_id'),
            'status' => CreditNoteStatus::Issued,
            'currency' => 'AUD',
            'reason' => 'Returned',
            'net_total' => '9.0900',
            'tax_total' => '0.9100',
            'total' => '10.0000',
            'issue_date' => now()->format('Y-m-d'),
            'title' => 'Credit note',
            'seller' => [],
            'customer' => ['display_name' => 'Customer'],
        ];
    }
}
