<?php

use App\Modules\Accounting\Actions\SyncInvoices;
use App\Modules\Accounting\Data\Settings\AccountingSyncSettings;
use App\Modules\Accounting\Jobs\SendToAccounting;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Accounting\Fixtures\FakeXero;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| The settings of the sync, the panel on an invoice, and starting it by hand
| (DES-0035).
*/

beforeEach(function () {
    MoneyFixtures::business();
    $this->xero = FakeXero::start();
    $this->accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $this->page = route('admin.settings.edit', ['module' => 'accounting', 'section' => 'sync']);
    $this->save = fn (array $values) => $this->actingAs($this->accounts)->put(route('admin.settings.update', ['module' => 'accounting', 'section' => 'sync']), [
        'enabled' => true, 'organisation_id' => 'org-1', 'sync_from' => '2027-01-01', 'sales_account' => '200', 'payment_account' => 'bank-1', 'payment_accounts' => ['cash' => 'till-1', 'online' => null], 'tax_rates' => ['gst' => 'OUTPUT'], ...$values,
    ]);
});

it('offers the accounts and tax rates of the organisation', function () {
    FakeXero::connect();

    $this->actingAs($this->accounts)->get($this->page)->assertInertia(fn (Assert $page) => $page
        ->component('accounting/admin/settings/sync')
        ->where('connection', ['system' => 'Xero', 'organisationId' => 'org-1', 'organisation' => 'Demo Company'])
        ->where('isRunning', true)
        ->has('rates', 3)
        ->missing('choices')
        ->loadDeferredProps(fn (Assert $page) => $page
            ->where('choices.error', null)
            ->where('choices.salesAccounts', [['value' => '200', 'label' => '200 - Sales']])
            ->has('choices.paymentAccounts', 2)
            ->where('choices.taxRates', [
                ['value' => 'OUTPUT', 'label' => 'GST on Income', 'percent' => '10.0000'],
                ['value' => 'EXEMPTOUTPUT', 'label' => 'GST Free Income', 'percent' => '0.0000'],
            ])));
});

it('opens without a connection and while Xero is down', function () {
    $this->actingAs($this->accounts)->get($this->page)->assertInertia(fn (Assert $page) => $page->where('connection', null)->where('isRunning', false)->where('overview', null));

    FakeXero::connect();
    $this->xero->refuse('GET Accounts', 503);
    $this->get($this->page)->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $page) => $page->whereNot('choices.error', null)->where('choices.salesAccounts', [])));
});

it('saves the choices', function () {
    ($this->save)([])->assertSessionHasNoErrors()->assertRedirect();

    expect(app(Settings::class)->get(AccountingSyncSettings::class))->enabled->toBeTrue()->organisation_id->toBe('org-1')
        ->payment_accounts->toBe(['cash' => 'till-1'])->tax_rates->toBe(['gst' => 'OUTPUT']);
});

it('is not switched on without what it needs', function (array $values, string $key) {
    ($this->save)($values)->assertSessionHasErrors($key);
    expect(app(Settings::class)->get(AccountingSyncSettings::class)->enabled)->toBeFalse();
})->with([
    'organisation' => [['organisation_id' => null], 'organisation_id'],
    'first day' => [['sync_from' => null], 'sync_from'],
    'no day' => [['sync_from' => '2027-02-31'], 'sync_from'],
    'sales account' => [['sales_account' => null], 'sales_account'],
    'payment account' => [['payment_account' => null], 'payment_account'],
    'unknown way of paying' => [['payment_accounts' => ['barter' => 'x']], 'payment_accounts'],
]);

it('shows and sends what has a problem', function () {
    Queue::fake();
    FakeXero::connect(['tax_rates' => []]);
    $invoice = MoneyFixtures::issuedInvoice();
    app(SyncInvoices::class)->handle();

    $this->actingAs($this->accounts)->get($this->page)->assertInertia(fn (Assert $page) => $page
        ->where('overview.problems', 1)->where('overview.synced', 0)
        ->where('overview.listed.0.invoiceId', $invoice->id)->where('overview.listed.0.number', $invoice->number)->where('overview.listed.0.statusLabel', 'Not sent'));

    $this->post(route('accounting.sync.run'))->assertRedirect();
    Queue::assertPushed(SendToAccounting::class, fn (SendToAccounting $job): bool => $job->problemsBefore !== null);
});

it('starts nothing while it is off', function () {
    Queue::fake();
    $this->actingAs($this->accounts)->post(route('accounting.sync.run'))->assertRedirect();

    Queue::assertNothingPushed();
});

it('keeps others out', function (DefaultRole $role) {
    $this->actingAs(MoneyFixtures::user($role));

    $this->get($this->page)->assertForbidden();
    $this->post(route('accounting.sync.run'))->assertForbidden();
})->with([DefaultRole::Agent, DefaultRole::FieldTechnician]);

it('shows on an invoice where it is in the books', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $panel = fn () => collect($this->actingAs($this->accounts)->get(route('invoices.show', $invoice))->assertOk()->inertiaProps('panels'))->firstWhere('component', 'accounting/invoice-sync')['props'] ?? null;
    expect($panel())->toBeNull();

    FakeXero::connect();
    expect($panel())->toBeNull();

    app(SyncInvoices::class)->handle();
    expect($panel())->toMatchArray(['system' => 'Xero', 'status' => 'synced', 'message' => null, 'url' => 'https://go.xero.com/AccountsReceivable/View.aspx?InvoiceID=invoices-1', 'canRetry' => false]);
});
