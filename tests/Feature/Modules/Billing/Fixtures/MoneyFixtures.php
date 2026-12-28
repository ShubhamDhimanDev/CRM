<?php

namespace Tests\Feature\Modules\Billing\Fixtures;

use App\Models\User;
use App\Modules\Billing\Actions\IssueCreditNote;
use App\Modules\Billing\Data\CreditNoteContent;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\InvoiceLine;
use App\Modules\Billing\Queries\InvoiceCopies;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Contracts\PermissionRegistry;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use App\Modules\Platform\Data\Settings\TaxSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Enums\TaxRounding;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Models\Setting;
use App\Modules\Platform\Models\Team;
use App\Modules\Quotes\Models\Quote;
use App\Modules\Quotes\Models\QuoteLine;
use Illuminate\Database\Eloquent\Model;

/**
 * What the tests of quotes, invoices, payments and catalogue items start
 * with: the settings of a business, users with the grants a new install
 * gives their role, and documents with lines.
 */
final class MoneyFixtures
{
    /**
     * The currency and timezone of the install, and a tax rate of 10 percent
     * (`gst`, the default) next to a rate of 0 percent (`exempt`).
     */
    public static function business(string $currency = 'AUD', string $timezone = 'UTC', bool $pricesIncludeTax = true, TaxRounding $rounding = TaxRounding::PerDocument): void
    {
        Setting::factory()->forGroup(RegionalSettings::class, ['currency' => $currency, 'timezone' => $timezone])->create();
        Setting::factory()->forGroup(TaxSettings::class, [
            'prices_include_tax' => $pricesIncludeTax,
            'rounding' => $rounding->value,
            'tax_label' => 'GST',
            'rates' => [
                ['key' => 'gst', 'name' => 'GST', 'percent' => '10.0000', 'archived' => false],
                ['key' => 'exempt', 'name' => 'No tax', 'percent' => '0.0000', 'archived' => false],
                ['key' => 'old', 'name' => 'Old GST', 'percent' => '12.5000', 'archived' => true],
            ],
            'default_rate_key' => 'gst',
        ])->create();
    }

    /**
     * A user with a default role and exactly the grants it has on a new
     * install. The Owner passes every check without grants.
     */
    public static function user(DefaultRole $role): User
    {
        $stored = Role::query()->where('name', $role->value)->first() ?? Role::factory()->template($role)->create();
        $grants = [];

        foreach (app(PermissionRegistry::class)->all() as $permission) {
            $grants = [...$grants, ...array_values(array_intersect_key($permission->defaultGrants(), [$role->value => true]))];
        }

        return userWithRole(grantPermissions($stored, $grants));
    }

    /**
     * A record of the user in a new team, of a colleague in that team, and of
     * somebody in another team.
     *
     * @template TRecord of Model
     *
     * @param  callable(Deal): TRecord  $record
     * @return array{own: TRecord, team: TRecord, other: TRecord}
     */
    public static function spread(User $user, callable $record): array
    {
        $colleague = User::factory()->create();
        $outsider = User::factory()->create();
        $team = Team::factory()->withMembers([$user, $colleague])->create();
        $otherTeam = Team::factory()->withMembers([$outsider])->create();

        return [
            'own' => $record(Deal::factory()->ownedBy($user, $team)->create()),
            'team' => $record(Deal::factory()->ownedBy($colleague, $team)->create()),
            'other' => $record(Deal::factory()->ownedBy($outsider, $otherTeam)->create()),
        ];
    }

    /**
     * A draft quote over 100.00 with one line that cost 37.1300.
     */
    public static function quote(?Deal $deal = null): Quote
    {
        $quote = Quote::factory()->forDeal($deal ?? Deal::factory()->create())->totalling('100.0000')->create();
        QuoteLine::factory()->create(['quote_id' => $quote->id, 'cost_price' => '37.1300']);

        return $quote;
    }

    /**
     * A draft invoice over 100.00 with one line that cost 37.1300.
     */
    public static function invoice(?Deal $deal = null, string $total = '100.0000'): Invoice
    {
        $invoice = Invoice::factory()->forDeal($deal ?? Deal::factory()->create())->totalling($total)->create();
        InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'cost_price' => '37.1300', 'unit_price' => $total, 'subtotal' => $total, 'net' => $total, 'total' => $total]);

        return $invoice;
    }

    /**
     * An issued invoice that can be paid.
     */
    public static function issuedInvoice(?Deal $deal = null, string $total = '100.0000'): Invoice
    {
        $invoice = self::invoice($deal, $total);
        $invoice->update([
            ...app(InvoiceCopies::class)->of($invoice),
            'status' => InvoiceStatus::Issued,
            'number' => fake()->unique()->numerify('INV-######'),
            'issued_at' => now(),
        ]);

        return $invoice;
    }

    /**
     * An issued invoice with a line for each total and the tax in it.
     *
     * @param  non-empty-list<array{0: numeric-string, 1: numeric-string}>  $lines
     */
    public static function taxedInvoice(array $lines, ?Deal $deal = null): Invoice
    {
        $invoice = self::issuedInvoice($deal);
        $invoice->lines()->delete();
        $total = Money::zero();
        $tax = Money::zero();

        foreach ($lines as $position => [$lineTotal, $lineTax]) {
            $total = $total->plus(Money::of($lineTotal));
            $tax = $tax->plus(Money::of($lineTax));
            InvoiceLine::factory()->create([
                'invoice_id' => $invoice->id,
                'position' => $position,
                'description' => 'Line '.($position + 1),
                'unit_price' => $lineTotal,
                'subtotal' => $lineTotal,
                'net' => Money::of($lineTotal)->minus(Money::of($lineTax)),
                'tax' => $lineTax,
                'total' => $lineTotal,
            ]);
        }

        $invoice->update(['subtotal' => $total, 'net_total' => $total->minus($tax), 'tax_total' => $tax, 'total' => $total, 'balance_due' => $total]);

        return $invoice->refresh();
    }

    /**
     * Credits this much of the first lines of an invoice, with tax.
     */
    public static function credit(Invoice $invoice, string ...$amounts): CreditNote
    {
        $lines = $invoice->lines()->pluck('id')->take(count($amounts))->all();

        return app(IssueCreditNote::class)->handle(null, $invoice, new CreditNoteContent('Returned', array_combine($lines, array_values($amounts))));
    }

    /**
     * The link in the customer's email.
     */
    public static function link(Quote|Invoice $document): PublicLink
    {
        return PublicLink::factory()->to($document)->create(['purpose' => $document::LINK_PURPOSE]);
    }

    /**
     * One line as the editor of a quote or invoice sends it.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function line(array $values = []): array
    {
        return ['description' => 'Tyre', 'quantity' => '1', 'unit_price' => '110', 'tax_rate_key' => 'gst', ...$values];
    }
}
