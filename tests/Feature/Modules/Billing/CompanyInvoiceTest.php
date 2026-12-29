<?php

use App\Modules\Billing\Queries\CompanyCredit;
use App\Modules\Contacts\Data\Settings\CompanyAssetSettings;
use App\Modules\Contacts\Models\Company;
use App\Modules\Contacts\Models\CompanyAsset;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
    $this->travelTo('2026-06-15 12:00:00');
    storeSettings(PaymentTermsSettings::class, ['due_days' => 7, 'terms_text' => 'Pay by card.']);
    storeSettings(CompanyAssetSettings::class, ['singular' => 'Vehicle', 'plural' => 'Vehicles', 'identifier' => 'Registration']);

    $this->company = Company::factory()->create([
        'name' => 'Dummy Fleet', 'business_number' => '12 345', 'email' => 'accounts@example.com', 'payment_due_days' => 30,
        'address_line1' => '1 Fleet Street', 'address_line2' => null, 'locality' => 'Sydney', 'region' => 'NSW', 'postcode' => '2000', 'country_code' => 'AU',
    ]);
    $this->contact = Contact::factory()->create(['company_id' => $this->company->id, 'display_name' => 'Ada King', 'first_name' => 'Ada', 'last_name' => 'King']);
    $this->deal = Deal::factory()->for($this->contact)->create();
    $this->actingAs($this->user = MoneyFixtures::user(DefaultRole::Accounts));
});

it('addresses the invoice to the company, with its terms, business number and vehicles', function () {
    $this->deal->assets()->attach(CompanyAsset::factory()->for($this->company)->create(['identifier' => 'ABC123', 'name' => 'Van']));
    $invoice = MoneyFixtures::invoice($this->deal);

    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh())
        ->company_id->toBe($this->company->id)
        ->due_date->toStartWith('2026-07-15')
        ->and($invoice->customer)->toMatchArray(['display_name' => 'Dummy Fleet', 'attention' => 'Ada King', 'address_line1' => '1 Fleet Street', 'email' => 'accounts@example.com'])
        ->and($invoice->customer['details'])->toContain(['label' => 'Business number', 'value' => '12 345'], ['label' => 'Vehicle', 'value' => 'ABC123, Van'])
        ->and($invoice->seller['terms_text'])->toBe("Your payment terms: 30 days from the invoice date.\n\nPay by card.");
});

it('keeps the usual terms where the company has none of its own', function (?int $days, string $due, string $terms) {
    $this->company->update(['payment_due_days' => $days]);
    $invoice = MoneyFixtures::issuedInvoice($this->deal);

    expect($invoice->refresh()->due_date)->toStartWith($due)
        ->and($invoice->seller['terms_text'])->toBe($terms);
})->with([
    'none' => [null, '2026-06-22', 'Pay by card.'],
    'the same' => [7, '2026-06-22', 'Pay by card.'],
    'on receipt' => [0, '2026-06-15', "Your payment terms: due on receipt.\n\nPay by card."],
]);

it('takes the address of the contact when the company has none', function () {
    $this->company->update(['address_line1' => null, 'locality' => null, 'region' => null, 'postcode' => null]);
    $this->contact->update(['address_line1' => '2 Home Road', 'locality' => 'Perth']);

    expect(MoneyFixtures::issuedInvoice($this->deal)->customer)->toMatchArray(['display_name' => 'Dummy Fleet', 'address_line1' => '2 Home Road', 'locality' => 'Perth']);
});

it('leaves an issued invoice alone when the company or the contact changes', function () {
    $invoice = MoneyFixtures::issuedInvoice($this->deal);
    $this->company->update(['name' => 'New Name', 'payment_due_days' => 1]);
    $this->contact->update(['company_id' => null]);

    expect($invoice->refresh())->company_id->toBe($this->company->id)->due_date->toStartWith('2026-07-15')
        ->and($invoice->customer['display_name'])->toBe('Dummy Fleet')
        ->and(MoneyFixtures::issuedInvoice($this->deal->refresh())->customer['display_name'])->toBe('Ada King');
});

it('leaves a private customer without a company', function () {
    $invoice = MoneyFixtures::issuedInvoice();

    expect($invoice->company_id)->toBeNull()->and($invoice->customer)->not->toHaveKey('attention');
});

it('shows the company on the page the customer opens', function () {
    $invoice = MoneyFixtures::issuedInvoice($this->deal);

    $this->get(route('platform.public_links.show', MoneyFixtures::link($invoice)->token))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('invoice.customerName', 'Dummy Fleet'));
});

it('counts what a company owes against its limit', function () {
    $credit = fn (): array => app(CompanyCredit::class)->totals($this->company->refresh());
    $this->company->update(['credit_limit' => '150']);
    MoneyFixtures::invoice($this->deal);
    MoneyFixtures::issuedInvoice();
    MoneyFixtures::issuedInvoice($this->deal);

    expect($credit())->toMatchArray(['outstanding' => '100.0000', 'overdue' => '0.0000', 'available' => '50.0000', 'isOverLimit' => false]);

    MoneyFixtures::issuedInvoice($this->deal)->update(['overdue_at' => now()]);
    MoneyFixtures::issuedInvoice($this->deal)->update(['balance_due' => '0']);

    expect($credit())->toMatchArray(['outstanding' => '200.0000', 'overdue' => '100.0000', 'available' => '0.0000', 'isOverLimit' => true]);
});

it('still issues an invoice for a company over its limit or on hold', function () {
    $this->company->update(['credit_limit' => '1', 'is_on_hold' => true]);
    $invoice = MoneyFixtures::invoice($this->deal);

    $this->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh()->number)->not->toBeNull();
});

it('lists only the invoices the user sees, and counts all of them', function () {
    $agent = MoneyFixtures::user(DefaultRole::Agent);
    $this->company->update(['owner_id' => $agent->id]);
    $mine = MoneyFixtures::issuedInvoice(Deal::factory()->for($this->contact)->ownedBy($agent)->create());
    MoneyFixtures::issuedInvoice($this->deal);

    $this->actingAs($agent)->get(route('companies.show', $this->company))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('panels', function ($panels) use ($mine): bool {
            $props = collect($panels)->firstWhere('component', 'billing/company-credit')['props'];

            return $props['credit']['outstanding'] === '200.0000' && array_column($props['unpaid']['invoices'], 'id') === [$mine->id];
        }));
});
