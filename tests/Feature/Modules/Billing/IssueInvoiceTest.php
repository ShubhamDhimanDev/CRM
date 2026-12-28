<?php

use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\MarkInvoiceOverdue;
use App\Modules\Billing\Actions\StoreInvoicePdf;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Mail\CustomerEmail;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Payments\Models\Payment;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\BusinessSettings;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Enums\DefaultRole;
use App\Modules\Platform\Models\PublicLink;
use App\Modules\Platform\Models\Setting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business(timezone: 'Australia/Sydney');
    Storage::fake('local');
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'invoice_sent', 'subject' => 'Invoice {{invoice.number}}', 'body' => 'See {{invoice.view_url}}']);
    $this->user = MoneyFixtures::user(DefaultRole::Accounts);
});

it('numbers and dates the invoice and stores its PDF', function () {
    Setting::factory()->forGroup(PaymentTermsSettings::class, ['due_days' => 7, 'document_title' => 'Tax invoice'])->create();
    $this->travelTo('2026-06-15 20:00:00');
    $invoice = MoneyFixtures::invoice();

    $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertRedirect(route('invoices.show', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh())
        ->status->toBe(InvoiceStatus::Issued)
        ->number->toBe('INV-00001')
        ->title->toBe('Tax invoice')
        ->issue_date->toStartWith('2026-06-16')
        ->due_date->toStartWith('2026-06-23')
        ->issued_by->toBe($this->user->id)
        ->and(Storage::disk('local')->get($invoice->pdf_path))->toStartWith('%PDF-')
        ->and(PublicLink::query()->sole()->subject->is($invoice))->toBeTrue();
});

it('keeps the seller and the customer as they were on the day of issue', function () {
    Setting::factory()->forGroup(BusinessSettings::class, ['legal_name' => 'Old Name Pty Ltd'])->create();
    $invoice = MoneyFixtures::invoice();
    $invoice->contact->update(['display_name' => 'First Customer']);
    $this->actingAs($this->user)->post(route('invoices.issue', $invoice->refresh()));

    Setting::query()->where('group', BusinessSettings::group())->sole()->update(['payload->legal_name' => 'New Name Pty Ltd']);
    $invoice->contact->update(['display_name' => 'Second Customer']);

    expect(json_encode($invoice->refresh()->seller))->toContain('Old Name')->not->toContain('New Name')
        ->and($invoice->customer['display_name'])->toBe('First Customer');
});

it('takes no number for an invoice that cannot be issued', function (Closure $break, string $field) {
    $invoice = MoneyFixtures::invoice();
    $break($invoice);

    $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertSessionHasErrors($field);
    $this->post(route('invoices.issue', $next = MoneyFixtures::invoice()));

    expect($invoice->refresh())->number->toBeNull()->status->toBe(InvoiceStatus::Draft)
        ->and($next->refresh()->number)->toBe('INV-00001');
})->with([
    'no lines' => [fn (Invoice $invoice) => $invoice->lines()->delete(), 'lines'],
    'total of zero' => [fn (Invoice $invoice) => $invoice->update(['total' => '0.0000']), 'invoice'],
    'deleted deal' => [fn (Invoice $invoice) => $invoice->deal->delete(), 'invoice'],
]);

it('gives the number back when issuing fails halfway', function () {
    $invoice = MoneyFixtures::invoice();
    Invoice::updated(fn () => throw new RuntimeException('Full disk.'));

    try {
        app(IssueInvoice::class)->handle(null, $invoice);
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('Full disk.');
    }

    Invoice::flushEventListeners();

    expect($invoice->refresh()->number)->toBeNull()
        ->and(app(IssueInvoice::class)->handle(null, $invoice)->number)->toBe('INV-00001')
        ->and(PublicLink::query()->count())->toBe(1);
});

it('issues once', function () {
    $invoice = MoneyFixtures::invoice();
    $this->actingAs($this->user)->post(route('invoices.issue', $invoice));
    $this->post(route('invoices.issue', $invoice))->assertSessionHasErrors('invoice');

    expect($invoice->refresh()->number)->toBe('INV-00001');
});

it('only lets a person issue what has to be reviewed', function () {
    $invoice = MoneyFixtures::invoice();
    $invoice->update(['needs_review' => true]);

    expect(fn () => app(IssueInvoice::class)->handle(null, $invoice))->toThrow(ValidationException::class);

    $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();
    expect($invoice->refresh())->needs_review->toBeFalse()->status->toBe(InvoiceStatus::Issued);
});

it('stays issued when its PDF fails, and makes the PDF when it is opened', function () {
    $invoice = MoneyFixtures::invoice();
    $this->mock(StoreInvoicePdf::class)->shouldReceive('handle')->andThrow(new RuntimeException('No font.'));
    $this->actingAs($this->user)->post(route('invoices.issue', $invoice))->assertSessionHasNoErrors();
    expect($invoice->refresh())->status->toBe(InvoiceStatus::Issued)->pdf_path->toBeNull();

    app()->offsetUnset(StoreInvoicePdf::class);
    app()->bind(StoreInvoicePdf::class);
    $this->get(route('invoices.pdf', $invoice))->assertOk();

    expect($invoice->refresh()->pdf_path)->not->toBeNull();
});

it('sends the invoice and marks it as sent once', function () {
    $invoice = MoneyFixtures::issuedInvoice();

    $this->actingAs($this->user)->post(route('invoices.send', $invoice), ['message' => 'Thanks!'])->assertSessionHasNoErrors();
    $sentAt = $invoice->refresh()->sent_at;
    $this->travel(1)->days();
    $this->post(route('invoices.send', $invoice));

    expect($invoice->refresh())->status->toBe(InvoiceStatus::Sent)
        ->and($invoice->sent_at->equalTo($sentAt))->toBeTrue()
        ->and(PublicLink::query()->count())->toBe(1)
        ->and(CustomerMessage::query()->pluck('subject')->unique()->all())->toBe(["Invoice {$invoice->number}"]);
    Mail::assertSent(CustomerEmail::class, 2);
});

it('does not count an invoice as sent when no email went out', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $invoice->contact()->update(['email' => null, 'email_normalized' => null]);

    $this->actingAs($this->user)->post(route('invoices.send', $invoice))->assertSessionHasNoErrors();

    expect($invoice->refresh())->status->toBe(InvoiceStatus::Issued)->sent_at->toBeNull()
        ->and(CustomerMessage::query()->sole()->status)->toBe(MessageStatus::Skipped);
});

it('sends neither a draft nor a void invoice', function (Closure $make) {
    $this->actingAs($this->user)->post(route('invoices.send', $make()))->assertSessionHasErrors('invoice');

    Mail::assertNothingSent();
})->with([
    'draft' => [fn () => MoneyFixtures::invoice()],
    'void' => [fn () => Invoice::factory()->issued()->void()->create()],
]);

it('voids an unpaid invoice with a reason, ends its link and stops reminders', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $link = MoneyFixtures::link($invoice);
    $reminder = ScheduledAction::factory()->forSubject($invoice)->create();

    $this->actingAs($this->user)->post(route('invoices.void', $invoice), ['reason' => ' '])->assertSessionHasErrors('reason');
    $this->post(route('invoices.void', $invoice), ['reason' => 'Wrong customer'])->assertSessionHasNoErrors();
    $this->post(route('invoices.void', $invoice), ['reason' => 'Again'])->assertSessionHasErrors('invoice');

    expect($invoice->refresh())
        ->status->toBe(InvoiceStatus::Void)
        ->void_reason->toBe('Wrong customer')
        ->voided_by->toBe($this->user->id)
        ->balance_due->isZero()->toBeTrue()
        ->total->storageValue()->toBe('100.0000')
        ->and($link->refresh()->revoked_at)->not->toBeNull()
        ->and($reminder->refresh()->status)->toBe(ScheduledActionStatus::Cancelled);
});

it('does not void an invoice with a payment', function () {
    $invoice = MoneyFixtures::issuedInvoice();
    $invoice->update(['status' => InvoiceStatus::PartiallyPaid, 'amount_paid' => '10.0000', 'balance_due' => '90.0000']);
    Payment::factory()->create(['invoice_id' => $invoice->id, 'amount' => '10.0000']);

    $this->actingAs($this->user)->post(route('invoices.void', $invoice), ['reason' => 'Mistake'])->assertSessionHasErrors('invoice');

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::PartiallyPaid);
});

it('marks only an unpaid invoice as overdue, once', function (string $balance, InvoiceStatus $status, bool $isOverdue) {
    $invoice = Invoice::factory()->totalling('100.0000')->issued(dueInDays: -1)->create(['status' => $status, 'balance_due' => $balance]);

    app(MarkInvoiceOverdue::class)->handle($invoice);
    $first = $invoice->refresh()->overdue_at;
    $this->travel(1)->days();
    app(MarkInvoiceOverdue::class)->handle($invoice);

    expect($first !== null)->toBe($isOverdue)
        ->and($invoice->refresh()->overdue_at?->toIso8601String())->toBe($first?->toIso8601String());
})->with([
    'unpaid' => ['100.0000', InvoiceStatus::Sent, true],
    'partly paid' => ['40.0000', InvoiceStatus::PartiallyPaid, true],
    'paid' => ['0.0000', InvoiceStatus::Paid, false],
    'void' => ['0.0000', InvoiceStatus::Void, false],
]);

it('deletes no deal and no contact with an issued invoice', function () {
    $deal = Deal::factory()->create();
    MoneyFixtures::issuedInvoice($deal);
    $admin = MoneyFixtures::user(DefaultRole::Admin);

    $this->actingAs($admin)->delete(route('deals.destroy', $deal))->assertSessionHasErrors();
    $this->delete(route('contacts.destroy', $deal->contact_id))->assertSessionHasErrors();

    expect($deal->refresh()->trashed())->toBeFalse()->and($deal->contact->trashed())->toBeFalse();
});
