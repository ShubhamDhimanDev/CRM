<?php

use App\Models\User;
use App\Modules\Accounting\Actions\SyncInvoices;
use App\Modules\Accounting\Enums\SyncStatus;
use App\Modules\Accounting\Jobs\SendToAccounting;
use App\Modules\Accounting\Models\AccountingInvoice;
use App\Modules\Accounting\Models\AccountingLink;
use App\Modules\Billing\Actions\VoidCreditNote;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Integrations\Enums\ConnectionStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Actions\RefundPayment;
use App\Modules\Payments\Actions\ReversePayment;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Data\RefundEntry;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Enums\DefaultRole;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Accounting\Fixtures\FakeXero;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Invoices, credit notes, payments and refunds go to Xero (DES-0035). Xero is
| a fake one that refuses what the real one refuses.
*/

beforeEach(function () {
    MoneyFixtures::business(timezone: 'Australia/Melbourne');
    Mail::fake();
    Storage::fake('local');
    $this->xero = FakeXero::start();
    $this->connection = FakeXero::connect();
    $this->invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000'], ['33.3300', '3.0300']]);
    $this->invoice->lines()->update(['tax_rate_key' => 'gst', 'tax_name' => 'GST']);
});

/** A run of the sync, a minute after what happened before. */
function sync(?CarbonImmutable $problemsBefore = null): ?int
{
    test()->travel(1)->minutes();

    return app(SyncInvoices::class)->handle($problemsBefore);
}

function pay(string $amount = '143.33', string $method = 'bank_transfer'): Payment
{
    return app(RecordManualPayment::class)->handle(null, test()->invoice->refresh(), new PaymentEntry($amount, $method, now()->toDateString(), sendReceipt: false));
}

function state(): ?AccountingInvoice
{
    return AccountingInvoice::query()->where('invoice_id', test()->invoice->id)->first();
}

/** @return array<string, mixed> The invoice as Xero has it */
function inXero(): array
{
    return test()->xero->invoice((string) test()->invoice->number);
}

it('sends an invoice with its customer once', function () {
    sync();
    $sent = inXero();

    expect($sent)->Type->toBe('ACCREC')->Status->toBe('AUTHORISED')->Url->toBe(route('invoices.show', $this->invoice))
        ->Date->toBe($this->invoice->issue_date)->DueDate->toBe($this->invoice->due_date)->CurrencyCode->toBe('AUD')->LineAmountTypes->toBe('Exclusive')
        ->and($sent['Total'])->toEqual(143.33)
        ->and($sent['LineItems'][0])->toEqual(['Description' => 'Line 1', 'Quantity' => 1.0, 'LineAmount' => 100.0, 'TaxAmount' => 10.0, 'TaxType' => 'OUTPUT', 'AccountCode' => '200'])
        ->and($this->xero->contacts[$sent['Contact']['ContactID']])->ContactNumber->toBe("crm-contact-{$this->invoice->contact_id}")->EmailAddress->toBe($this->invoice->customer['email'])
        ->and(state())->status->toBe(SyncStatus::Synced)->message->toBeNull()->synced_at->not->toBeNull()
        ->and($this->xero->writes)->toBe(['PUT Contacts', 'PUT Invoices']);

    sync();
    $this->invoice->touch();
    sync();
    expect($this->xero->writes)->toHaveCount(2);
});

it('sends nothing while it is off, not connected, or connected to another organisation', function (Closure $change) {
    $change();
    sync();

    expect($this->xero->writes)->toBe([])->and(state())->toBeNull();
})->with([
    'off' => [fn () => FakeXero::settings(['enabled' => false])],
    'not connected' => [fn () => test()->connection->delete()],
    'another organisation' => [fn () => FakeXero::settings(['organisation_id' => 'org-9'])],
    'the module is off' => [fn () => switchOffAccounting()],
]);

function switchOffAccounting(): void
{
    app(SetModuleEnabled::class)->handle(User::factory()->create(), 'accounting', false);
}

it('leaves out drafts, older invoices and those voided before they were sent', function () {
    MoneyFixtures::invoice();
    app(VoidInvoice::class)->handle(null, $this->invoice, 'Wrong');
    MoneyFixtures::issuedInvoice()->update(['issue_date' => '2026-06-30']);
    $first = MoneyFixtures::issuedInvoice();
    $first->update(['issue_date' => '2026-07-01']);
    FakeXero::settings(['sync_from' => '2026-07-01']);

    sync();

    expect(array_column($this->xero->invoices, 'InvoiceNumber'))->toBe([$first->number]);
});

it('sends payments to the account of their way of paying', function () {
    $this->travelTo('2026-12-30 22:00:00'); // The next morning in Melbourne.
    $this->connection->update(['token_expires_at' => now()->addMinutes(30)]);
    Payment::factory()->online()->create(['invoice_id' => $this->invoice->id, 'amount' => '43.3300']);
    $this->invoice->touch();
    pay('100');
    sync();

    expect(array_map(fn (array $payment): array => [$payment['Account']['AccountID'], $payment['Amount'], $payment['Date']], array_values($this->xero->payments)))->toEqual([
        ['clearing-1', 43.33, '2026-12-31'],
        ['bank-1', 100.0, Payment::query()->latest('id')->firstOrFail()->paid_at->setTimezone('Australia/Melbourne')->toDateString()],
    ])->and(inXero()['AmountDue'])->toEqual(0);
});

it('takes back a payment that was reversed', function () {
    $payment = pay();
    sync();
    app(ReversePayment::class)->handle(null, $payment, 'Bounced');
    sync();

    expect(inXero()['AmountDue'])->toEqual(143.33)
        ->and($this->xero->payments['payments-1']['Status'])->toBe('DELETED')
        ->and(AccountingLink::query()->where('type', 'payment')->count())->toBe(0);

    pay('43.33');
    sync();
    expect(inXero()['AmountDue'])->toEqual(100);
});

it('sets a credit note against what is due', function () {
    sync();
    $note = MoneyFixtures::credit($this->invoice, '44');
    sync();

    $sent = array_values($this->xero->creditNotes)[0];
    expect($sent)->Type->toBe('ACCRECCREDIT')->CreditNoteNumber->toBe($note->number)->Reference->toBe("Credit for {$this->invoice->number} (CRM {$note->id})")
        ->and($sent['Contact'])->toBe(['ContactID' => inXero()['Contact']['ContactID']])
        ->and($sent['LineItems'][0])->LineAmount->toEqual(40)->TaxAmount->toEqual(4)
        ->and(inXero()['AmountDue'])->toEqual(99.33)
        ->and(state()?->status)->toBe(SyncStatus::Synced);

    app(VoidCreditNote::class)->handle(null, $note, 'Wrong');
    sync();
    expect(inXero()['AmountDue'])->toEqual(143.33)->and($this->xero->allocations)->toBe([])
        ->and(array_values($this->xero->creditNotes)[0]['Status'])->toBe('VOIDED');
});

it('gives money back out of the credit note', function () {
    $payment = pay();
    sync();
    MoneyFixtures::credit($this->invoice, '44');
    app(RefundPayment::class)->handle(null, $payment->refresh(), new RefundEntry('44', 'cash', now()->toDateString()));
    sync();

    $refund = array_values($this->xero->payments)[1];
    expect($refund['CreditNote'])->toBe(['CreditNoteID' => 'creditNotes-1'])->and($refund['Amount'])->toEqual(44)->and($refund['Account'])->toBe(['AccountID' => 'bank-1'])
        ->and($this->xero->allocations)->toBe([])->and(state()?->status)->toBe(SyncStatus::Synced);
});

it('rearranges what is there when an invoice was credited before it was paid', function () {
    MoneyFixtures::credit($this->invoice, '44');
    sync();
    expect($this->xero->allocations)->toHaveCount(1);

    // The whole amount arrives although only 99.33 was due.
    $payment = Payment::factory()->create(['invoice_id' => $this->invoice->id, 'amount' => '143.3300']);
    PaymentRefund::factory()->create(['payment_id' => $payment->id, 'amount' => '44.0000']);
    $this->invoice->touch();
    sync();

    expect($this->xero->allocations)->toBe([])->and(inXero()['AmountDue'])->toEqual(0)
        ->and(array_column($this->xero->payments, 'Amount'))->toEqual([143.33, 44])
        ->and(state()?->status)->toBe(SyncStatus::Synced);
});

it('waits for a refund that is still on its way', function () {
    $payment = pay();
    MoneyFixtures::credit($this->invoice, '44');
    $refund = PaymentRefund::factory()->create(['payment_id' => $payment->id, 'amount' => '44.0000', 'external_id' => null]);
    sync();
    expect($this->xero->payments)->toHaveCount(1)->and(state()?->status)->toBe(SyncStatus::Waiting);

    $refund->update(['external_id' => 're_1']);
    sync();
    expect($this->xero->payments)->toHaveCount(2)->and(state()?->status)->toBe(SyncStatus::Synced);
});

it('asks a person to look at money that has no place in the books', function (string $paid, ?string $refunded, string $words) {
    $accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $payment = Payment::factory()->create(['invoice_id' => $this->invoice->id, 'amount' => $paid]);

    if ($refunded !== null) {
        PaymentRefund::factory()->create(['payment_id' => $payment->id, 'amount' => $refunded]);
    }

    sync();

    expect(state())->status->toBe(SyncStatus::Attention)->message->toContain($words)
        ->and(inXero()['AmountDue'])->toEqual(0)
        ->and($accounts->notifications()->get()->where('data.type_key', 'accounting.sync_problem'))->toHaveCount(1);
})->with([
    'more than was asked' => ['150.0000', null, '6.67 more than the invoice asks for'],
    'given back without a credit note' => ['143.3300', '20.0000', '20.00 was given back without a credit note'],
]);

it('voids an invoice there that is void here', function () {
    $payment = pay();
    sync();
    app(ReversePayment::class)->handle(null, $payment, 'Bounced');
    app(VoidInvoice::class)->handle(null, $this->invoice->refresh(), 'Wrong customer');
    sync();

    expect($this->xero->invoices['invoices-1']['Status'])->toBe('VOIDED')
        ->and(state()?->status)->toBe(SyncStatus::Synced)
        ->and(AccountingLink::query()->whereNotNull('invoice_id')->count())->toBe(0);
});

it('takes a document that somebody voided there as gone', function () {
    sync();
    $this->xero->invoices['invoices-1']['Status'] = 'VOIDED';
    app(VoidInvoice::class)->handle(null, $this->invoice->refresh(), 'Wrong customer');
    sync();

    expect(state()?->status)->toBe(SyncStatus::Synced);
});

it('makes nothing twice when an answer got lost', function (string $call) {
    $payment = pay();
    MoneyFixtures::credit($this->invoice, '44');
    app(RefundPayment::class)->handle(null, $payment->refresh(), new RefundEntry('20', 'cash', now()->toDateString()));
    $this->xero->loseAnswerOf($call);

    sync();
    expect(state()?->status)->toBe(SyncStatus::Waiting);
    sync();

    expect(state()?->status)->toBe(SyncStatus::Synced)
        ->and($this->xero->contacts)->toHaveCount(1)->and($this->xero->invoices)->toHaveCount(1)->and($this->xero->creditNotes)->toHaveCount(1)
        ->and(array_column($this->xero->payments, 'Amount'))->toEqual([143.33, 20])
        ->and(AccountingLink::query()->whereNull('external_id')->count())->toBe(0);
})->with(['PUT Contacts', 'PUT Invoices', 'PUT Payments', 'PUT CreditNotes']);

it('finds an allocation whose answer got lost', function () {
    MoneyFixtures::credit($this->invoice, '44');
    $this->xero->loseAnswerOf('PUT CreditNotes/Allocations');
    sync();
    sync();

    expect($this->xero->allocations)->toHaveCount(1)->and(state()?->status)->toBe(SyncStatus::Synced);
});

it('takes back what was made without the CRM knowing', function () {
    $this->xero->loseAnswerOf('PUT Invoices');
    sync();
    app(VoidInvoice::class)->handle(null, $this->invoice->refresh(), 'Wrong customer');
    sync();

    expect($this->xero->invoices['invoices-1']['Status'])->toBe('VOIDED')->and(state()?->status)->toBe(SyncStatus::Synced);
});

it('never touches an invoice there that the CRM did not make', function () {
    $this->xero->invoices['theirs'] = ['InvoiceID' => 'theirs', 'Type' => 'ACCREC', 'Status' => 'AUTHORISED', 'InvoiceNumber' => $this->invoice->number, 'Contact' => ['ContactID' => 'x'], 'LineItems' => [['LineAmount' => 143.33, 'TaxAmount' => 0]]];
    $theirs = $this->xero->invoices['theirs'];

    sync();
    sync(CarbonImmutable::now()->addMinute());

    expect(state())->status->toBe(SyncStatus::Failed)->message->toBe('Xero says: Invoice # must be unique.')
        ->and($this->xero->invoices)->toBe(['theirs' => $theirs]);
});

it('says what Xero refused, tells the people once, and tries again after a day or when asked', function () {
    $accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $other = MoneyFixtures::issuedInvoice();
    $this->xero->refuse('PUT Invoices', 400, FakeXero::problem('The document date cannot be before the period lock date.'));
    sync();

    $notifications = fn () => $accounts->notifications()->get()->where('data.type_key', 'accounting.sync_problem');
    expect(state())->status->toBe(SyncStatus::Failed)->message->toBe('Xero says: The document date cannot be before the period lock date.')
        ->and($notifications()->pluck('data.title')->all())->toBe(['2 invoices have a problem in Xero']);

    $this->xero->accept();
    sync();
    expect($this->xero->invoices)->toBe([]);

    sync(CarbonImmutable::now()->addMinute());
    expect($this->xero->invoices)->toHaveCount(2)->and(state()?->status)->toBe(SyncStatus::Synced);

    $this->xero->refuse('PUT Payments', 400, FakeXero::problem('No.'));
    pay();
    sync();
    $this->xero->accept();
    $this->travel(25)->hours();
    IntegrationConnection::query()->update(['token_expires_at' => now()->addHour()]);
    sync();
    expect($this->xero->payments)->toHaveCount(1)->and($notifications())->toHaveCount(2)->and($other->refresh()->status->value)->toBe('issued');
});

it('refuses to send a tax rate nobody chose', function () {
    FakeXero::settings(['tax_rates' => []]);
    sync();

    expect(state())->status->toBe(SyncStatus::Failed)->message->toContain('Choose the Xero tax rate for "GST"')
        ->and($this->xero->writes)->toBe([]);
});

it('stops when Xero cannot be reached and goes on later', function (Closure $trouble, ?int $goOnAfter) {
    MoneyFixtures::issuedInvoice();
    $trouble($this->xero);

    expect(sync())->toBe($goOnAfter)->and(AccountingInvoice::query()->count())->toBe(1)
        ->and(AccountingInvoice::query()->sole()->status)->toBe(SyncStatus::Waiting);

    $this->xero->accept();
    sync();
    expect($this->xero->invoices)->toHaveCount(2);
})->with([
    'no answer' => [fn (FakeXero $xero) => $xero->breakOn('PUT Invoices'), null],
    'in trouble' => [fn (FakeXero $xero) => $xero->refuse('PUT Invoices', 503), null],
    'too many calls' => [fn (FakeXero $xero) => $xero->refuse('PUT Invoices', 429, [], ['Retry-After' => '37']), 37],
]);

it('stops everything when the organisation was disconnected at Xero', function () {
    $this->xero->refuse('GET Contacts', 403, ['Title' => 'Forbidden']);
    sync();

    expect($this->connection->refresh()->status)->toBe(ConnectionStatus::Error)->and($this->xero->writes)->toBe([]);
});

it('uses the customer who is in Xero already', function (?string $email, int $contacts) {
    $this->xero->contacts['theirs'] = ['ContactID' => 'theirs', 'Name' => mb_strtoupper($this->invoice->customer['display_name']), 'EmailAddress' => $email ?? $this->invoice->customer['email']];
    sync();

    expect($this->xero->contacts)->toHaveCount($contacts)
        ->and($this->xero->contacts['theirs']['Name'])->toBe(mb_strtoupper($this->invoice->customer['display_name']))
        ->and(state()?->status)->toBe(SyncStatus::Synced);

    if ($contacts === 2) {
        expect($this->xero->contacts['contacts-2']['Name'])->toBe("{$this->invoice->customer['display_name']} (CRM {$this->invoice->contact_id})");
    }
})->with(['same person' => [null, 1], 'another person of that name' => ['else@example.com', 2]]);

it('sends the new details of a customer with the next invoice', function () {
    sync();
    $next = MoneyFixtures::issuedInvoice($this->invoice->deal);
    $next->update(['customer' => [...$next->customer ?? [], 'email' => 'new@example.com']]);
    sync();

    expect($this->xero->contacts)->toHaveCount(1)->and($this->xero->contacts['contacts-1'])->EmailAddress->toBe('new@example.com')
        ->and($this->xero->writes)->toBe(['PUT Contacts', 'PUT Invoices', 'POST Contacts', 'PUT Invoices']);
});

it('starts again for another organisation', function () {
    sync();
    $this->connection->update(['external_account_id' => 'org-2']);
    FakeXero::settings(['organisation_id' => 'org-2']);
    [$this->xero->organisation, $this->xero->contacts, $this->xero->invoices] = ['org-2', [], []];
    sync();

    expect(AccountingLink::query()->where('organisation_id', 'org-2')->where('type', 'invoice')->count())->toBe(1)
        ->and(state())->organisation_id->toBe('org-2')->status->toBe(SyncStatus::Synced);
});

it('never runs twice at the same time', function () {
    $lock = Cache::lock(SyncInvoices::LOCK, 600);
    $lock->get();

    expect(sync())->toBeNull()->and($this->xero->writes)->toBe([]);
    $lock->release();
});

it('runs every five minutes, and goes on by itself', function () {
    Queue::fake();
    $this->xero->refuse('PUT Contacts', 429, [], ['Retry-After' => '30']);
    app()->call([new SendToAccounting, 'handle']);
    Queue::assertPushed(SendToAccounting::class, fn (SendToAccounting $job): bool => $job->delay === 30 && $job->queue === 'integrations');

    $this->artisan('schedule:list')->expectsOutputToContain('accounting:sync');
});

it('sends an invoice of nothing', function () {
    $this->invoice = MoneyFixtures::taxedInvoice([['0.0000', '0.0000']]);
    sync();

    expect(inXero()['Total'])->toEqual(0)->and(state()?->status)->toBe(SyncStatus::Synced)->and(Invoice::query()->count())->toBe(2);
});
