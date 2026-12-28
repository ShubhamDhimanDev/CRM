<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Billing\Actions\SendInvoice;
use App\Modules\Billing\Actions\VoidCreditNote;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Documents\CreditNoteDocument;
use App\Modules\Billing\Enums\CreditNoteStatus;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\CreditNote;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Contacts\Actions\MergeContacts;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Models\Payment;
use App\Modules\Pipelines\Actions\ChangeDealOwner;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Credit notes (DES-0023): the tax they take back, what they do to an invoice
| and its balance, and who may make and see them.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Storage::fake('local');
    Mail::fake();
});

function payInvoice(Invoice $invoice, string $amount): Payment
{
    return app(RecordManualPayment::class)->handle(null, $invoice, new PaymentEntry($amount, 'bank_transfer', now()->toDateString(), sendReceipt: false));
}

it('takes back the tax that was charged, to the cent, however it is split', function (string $total, string $tax, array $credits, array $taxes) {
    $invoice = MoneyFixtures::taxedInvoice([[$total, $tax]]);

    foreach ($credits as $index => $credit) {
        $creditNote = MoneyFixtures::credit($invoice, $credit);

        expect($creditNote->tax_total->storageValue())->toBe($taxes[$index])
            ->and($creditNote->net_total->plus($creditNote->tax_total)->equals($creditNote->total))->toBeTrue();
    }

    expect($invoice->refresh())->status->toBe(InvoiceStatus::Credited)->balance_due->isZero()->toBeTrue();
})->with([
    'in one go' => ['110.0000', '10.0000', ['110'], ['10.0000']],
    'a part and the rest' => ['110.0000', '10.0000', ['27.50', '82.50'], ['2.5000', '7.5000']],
    'thirds that do not divide' => ['100.0000', '9.0900', ['33.33', '33.33', '33.34'], ['3.0300', '3.0300', '3.0300']],
    'cents' => ['0.0300', '0.0100', ['0.01', '0.01', '0.01'], ['0.0000', '0.0100', '0.0000']],
    // The invoice rounded its tax per document, so this line has a cent less than its rate says.
    'a rounded line' => ['11.0000', '0.9900', ['11'], ['0.9900']],
    'a line without tax' => ['50.0000', '0.0000', ['20', '30'], ['0.0000', '0.0000']],
]);

it('credits lines with and without tax apart', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000'], ['50.0000', '0.0000'], ['22.0000', '2.0000']]);

    $creditNote = MoneyFixtures::credit($invoice, '55', '10');

    expect($creditNote)->net_total->storageValue()->toBe('60.0000')->tax_total->storageValue()->toBe('5.0000')->total->storageValue()->toBe('65.0000')
        ->number->toBe('CN-00001')->reason->toBe('Returned')
        ->and($creditNote->lines)->toHaveCount(2)
        ->and($invoice->refresh())->credited_total->storageValue()->toBe('65.0000')->balance_due->storageValue()->toBe('117.0000')
        ->status->toBe(InvoiceStatus::Issued);
});

it('refuses to credit more than is left, and takes no number for it', function (array $amounts, string $key) {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000'], ['50.0000', '0.0000']]);
    MoneyFixtures::credit($invoice, '60');

    try {
        MoneyFixtures::credit($invoice, ...$amounts);
        $errors = [];
    } catch (ValidationException $exception) {
        $errors = array_keys($exception->errors());
    }

    expect($errors)->toBe([str_replace('first', (string) $invoice->lines->first()->id, $key)])
        ->and(CreditNote::query()->count())->toBe(1)
        ->and(MoneyFixtures::credit($invoice, '50')->number)->toBe('CN-00002');
})->with([
    'more than is left' => [['50.01'], 'amounts.first'],
    'a negative amount' => [['-1'], 'amounts.first'],
    'a part of a cent' => [['1.005'], 'amounts.first'],
    'no number' => [['ten'], 'amounts.first'],
    'nothing' => [['0', ''], 'amounts'],
]);

it('refuses a line of another invoice', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    $foreign = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts))
        ->post(route('credit-notes.store', $invoice), ['reason' => 'Returned', 'amounts' => [$foreign->lines->first()->id => '10']])
        ->assertSessionHasErrors('amounts');

    expect(CreditNote::query()->count())->toBe(0);
});

it('credits only invoices that were issued', function (InvoiceStatus $status, bool $isAllowed) {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    $invoice->update(['status' => $status]);
    $credit = fn () => MoneyFixtures::credit($invoice, '10');

    $isAllowed ? expect($credit()->status)->toBe(CreditNoteStatus::Issued) : expect($credit)->toThrow(ValidationException::class);
})->with([
    'draft' => [InvoiceStatus::Draft, false],
    'issued' => [InvoiceStatus::Issued, true],
    'sent' => [InvoiceStatus::Sent, true],
    'partly paid' => [InvoiceStatus::PartiallyPaid, true],
    'paid' => [InvoiceStatus::Paid, true],
    'void' => [InvoiceStatus::Void, false],
    'credited' => [InvoiceStatus::Credited, false],
    'discarded' => [InvoiceStatus::Discarded, false],
]);

it('works out what is owed from payments and credit notes in any order', function (array $steps, string $balance, InvoiceStatus $status, string $label) {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);

    foreach ($steps as [$step, $amount]) {
        $step === 'pay' ? payInvoice($invoice, $amount) : MoneyFixtures::credit($invoice, $amount);
    }

    $shown = $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts))->get(route('invoices.show', $invoice))->inertiaProps('invoice');
    expect($invoice->refresh())->balance_due->storageValue()->toBe($balance)->status->toBe($status)
        ->and($shown['statusLabel'])->toBe($label);
})->with([
    'a part, not paid' => [[['credit', '10']], '100.0000', InvoiceStatus::Issued, 'Issued'],
    'a part, then the rest is paid' => [[['credit', '10'], ['pay', '100']], '0.0000', InvoiceStatus::Paid, 'Paid'],
    'a part is paid, then the rest is credited' => [[['pay', '60'], ['credit', '50']], '0.0000', InvoiceStatus::Paid, 'Paid'],
    'a part after it was paid' => [[['pay', '110'], ['credit', '11']], '-11.0000', InvoiceStatus::Paid, 'Paid - refund due'],
    'everything after it was paid' => [[['pay', '110'], ['credit', '110']], '-110.0000', InvoiceStatus::Credited, 'Credited - refund due'],
    'everything, never paid' => [[['credit', '110']], '0.0000', InvoiceStatus::Credited, 'Credited'],
]);

it('keeps the credit note as it was issued', function () {
    Setting::factory()->forGroup(BusinessSettings::class, ['legal_name' => 'Example Tyres Pty Ltd', 'identifiers' => [['label' => 'ABN', 'value' => '51 824 753 556', 'show_on_documents' => true]]])->create();
    Setting::factory()->forGroup(PaymentTermsSettings::class, ['credit_note_title' => 'Adjustment note'])->create();
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    $creditNote = MoneyFixtures::credit($invoice, '55');
    $customer = $invoice->contact->display_name;
    $invoice->contact->update(['display_name' => 'Renamed']);

    $document = app(CreditNoteDocument::class)->data($creditNote->refresh());
    $printed = json_encode([$document->view, $creditNote->seller]);

    // What an Australian adjustment note has to say.
    expect($document->title)->toBe('Adjustment note')
        ->and($document->number)->toBe('CN-00001')
        ->and($document->view['invoice'][0]['value'])->toBe($invoice->number)
        ->and($document->view['invoice'][1]['value'])->not->toBeEmpty()
        ->and($document->view['customer'][0])->toBe($customer)
        ->and($document->view['reason'])->toBe('Returned')
        ->and($document->view['taxes'])->toHaveCount(1)
        ->and($printed)->toContain('51 824 753 556')->toContain('5.00')->toContain('55.00')->not->toContain('37.13');
    Storage::disk('local')->assertExists($creditNote->pdf_path);
});

it('voids a credit note, so the customer owes the amount again', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    $creditNote = MoneyFixtures::credit($invoice, '110');

    $void = app(VoidCreditNote::class)->handle(null, $creditNote, 'Wrong invoice');

    expect($void)->status->toBe(CreditNoteStatus::Void)->void_reason->toBe('Wrong invoice')->number->toBe('CN-00001')
        ->and($invoice->refresh())->status->toBe(InvoiceStatus::Issued)->balance_due->storageValue()->toBe('110.0000')->credited_total->isZero()->toBeTrue()
        // The line can be credited again, with all of its tax.
        ->and(MoneyFixtures::credit($invoice, '110')->tax_total->storageValue())->toBe('10.0000')
        ->and(fn () => app(VoidCreditNote::class)->handle(null, $creditNote, 'Again'))->toThrow(ValidationException::class);
});

it('neither voids nor sends an invoice that was credited', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    MoneyFixtures::credit($invoice, '10');

    expect(fn () => app(VoidInvoice::class)->handle(null, $invoice, 'Mistake'))->toThrow(ValidationException::class, 'credit note');

    MoneyFixtures::credit($invoice, '100');

    expect(fn () => app(SendInvoice::class)->handle(null, $invoice))->toThrow(ValidationException::class, 'credited in full')
        ->and(fn () => payInvoice($invoice, '10'))->toThrow(ValidationException::class, 'credited in full');
});

it('emails the credit note with its PDF', function () {
    MessageTemplate::factory()->create(['key' => 'credit_note_sent', 'channel' => 'email', 'subject' => '{{ credit_note.title }} {{ credit_note.number }}', 'body' => '{{ credit_note.total }} on {{ invoice.number }}: {{ credit_note.reason }} {{ invoice.view_url }}']);
    $creditNote = MoneyFixtures::credit(MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]), '55');
    $creditNote->contact->update(['email' => 'jo@example.com']);

    $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts))
        ->post(route('credit-notes.send', $creditNote), ['message' => 'Sorry about that'])
        ->assertRedirect(route('invoices.show', $creditNote->invoice_id));

    $message = CustomerMessage::query()->sole();
    expect($message)->to_address->toBe('jo@example.com')->subject->toBe('Credit note CN-00001')
        ->and($message->body)->toContain('55.00')->toContain('Returned')->toContain('Sorry about that')->toContain('/p/')
        ->and($creditNote->refresh()->sent_at)->not->toBeNull();

    app(VoidCreditNote::class)->handle(null, $creditNote, 'Mistake');
    $this->post(route('credit-notes.send', $creditNote))->assertSessionHasErrors('credit_note');
});

it('gives each role what it may do with credit notes', function (DefaultRole $role, array $view, array $write) {
    $user = MoneyFixtures::user($role);
    $creditNotes = MoneyFixtures::spread($user, fn (Deal $deal): CreditNote => MoneyFixtures::credit(MoneyFixtures::taxedInvoice([['110.0000', '10.0000']], $deal), '10'));
    $this->actingAs($user);

    foreach ($creditNotes as $key => $creditNote) {
        $amounts = [$creditNote->lines->first()->invoice_line_id => '10'];
        $canWrite = in_array($key, $write, true);

        $this->get(route('credit-notes.pdf', $creditNote))->assertStatus(in_array($key, $view, true) ? 200 : 403);
        $this->get(route('credit-notes.create', $creditNote->invoice_id))->assertStatus($canWrite ? 200 : 403);
        $this->postJson(route('credit-notes.calculate', $creditNote->invoice_id), ['amounts' => $amounts])->assertStatus($canWrite ? 200 : 403);
        $this->post(route('credit-notes.store', $creditNote->invoice_id), ['reason' => 'More', 'amounts' => $amounts])->assertStatus($canWrite ? 302 : 403);
        $this->post(route('credit-notes.void', $creditNote), ['reason' => 'Mistake'])->assertStatus($canWrite ? 302 : 403);
    }

    $index = $this->get(route('credit-notes.index'));
    $view === []
        ? $index->assertForbidden()
        : expect(collect($index->inertiaProps('rows.data'))->pluck('id')->intersect(array_map(fn (CreditNote $note): int => $note->id, $creditNotes))->count())->toBe(count($view));
    $this->post(route('credit-notes.export'))->assertStatus($write === [] ? 403 : 200);
})->with([
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other'], ['own', 'team', 'other']],
    'manager' => [DefaultRole::Manager, ['own', 'team'], []],
    'agent' => [DefaultRole::Agent, ['own'], []],
    'field technician' => [DefaultRole::FieldTechnician, [], []],
]);

it('shows the form what is left and works out the rest while someone types', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000'], ['50.0000', '0.0000']]);
    payInvoice($invoice, '100');
    MoneyFixtures::credit($invoice, '27.50');
    [$first, $second] = $invoice->lines->modelKeys();
    $this->actingAs(MoneyFixtures::user(DefaultRole::Accounts));

    $this->get(route('credit-notes.create', $invoice))
        ->assertInertia(fn (Assert $page) => $page->component('billing/credit-notes/create')
            ->where('invoice.lines.0.left', '82.5000')->where('invoice.lines.1.left', '50.0000')->where('invoice.balanceDue', '32.5000'));
    $this->postJson(route('credit-notes.calculate', $invoice), ['amounts' => [$first => '82.50', $second => '']])
        ->assertExactJson([
            'lines' => [['id' => $first, 'net' => '75.0000', 'tax' => '7.5000', 'total' => '82.5000']],
            'netTotal' => '75.0000', 'taxTotal' => '7.5000', 'total' => '82.5000', 'balanceAfter' => '-50.0000',
        ]);
    $this->postJson(route('credit-notes.calculate', $invoice), ['amounts' => [$first => '82.51']])->assertJsonValidationErrors("amounts.{$first}");

    expect(CreditNote::query()->count())->toBe(1);
});

it('shows the customer the credit note and nothing of others', function () {
    $invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
    $creditNote = MoneyFixtures::credit($invoice, '110');
    $void = MoneyFixtures::credit($other = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]), '10');
    $link = MoneyFixtures::link($invoice);
    $pdf = fn (CreditNote $note): string => route('credit-notes.public.pdf', [$link->token, $note]);

    $props = $this->get($link->url())->assertOk()->inertiaProps('invoice');
    expect($props)->isCredited->toBeTrue()->isPaid->toBeFalse()->refundDue->toBeNull()
        ->and($props['creditNotes'])->toHaveCount(1)
        ->and($props['creditNotes'][0]['number'])->toBe($creditNote->number)
        ->and(json_encode($props))->not->toContain('"id"');
    $this->get($props['creditNotes'][0]['pdfUrl'])->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get($pdf($void))->assertNotFound();

    app(VoidCreditNote::class)->handle(null, $creditNote, 'Mistake');
    $this->get($pdf($creditNote))->assertNotFound();
    expect($this->get($link->url())->inertiaProps('invoice.creditNotes'))->toBe([]);
});

it('follows the invoice to a new owner and to the contact that is kept', function () {
    $deal = Deal::factory()->create();
    $creditNote = MoneyFixtures::credit(MoneyFixtures::taxedInvoice([['110.0000', '10.0000']], $deal), '10');
    $owner = MoneyFixtures::user(DefaultRole::Agent);

    app(ChangeDealOwner::class)->handle(null, $deal, $owner);
    expect($creditNote->refresh()->owner_id)->toBe($owner->id)->and($creditNote->invoice->owner_id)->toBe($owner->id);

    $survivor = Contact::factory()->create();
    app(MergeContacts::class)->handle(null, $survivor, $deal->contact);
    expect($creditNote->refresh()->contact_id)->toBe($survivor->id);
});

it('writes what happened on the timeline of the invoice', function () {
    $creditNote = MoneyFixtures::credit(MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]), '10');
    app(VoidCreditNote::class)->handle(null, $creditNote, 'Mistake');

    expect(Activity::query()->where('type', 'like', 'billing.credit_note%')->orderBy('id')->pluck('type')->all())
        ->toBe(['billing.credit_note_issued', 'billing.credit_note_voided']);
});
