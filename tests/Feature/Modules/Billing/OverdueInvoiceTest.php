<?php

use App\Modules\Activities\Models\Activity;
use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Billing\Actions\AlertInvoiceOverdue;
use App\Modules\Billing\Actions\IssueInvoice;
use App\Modules\Billing\Actions\MarkInvoiceOverdue;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Events\InvoiceOverdue;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Communications\Enums\MessageStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Payments\Models\Payment;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Data\Settings\PaymentTermsSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    MoneyFixtures::business(timezone: 'Australia/Sydney');
    storeSettings(PaymentTermsSettings::class, ['due_days' => 14, 'terms_text' => null, 'bank_details' => [], 'document_title' => 'Invoice', 'invoice_footer' => null]);

    // The rule and the text a new install of the pack gets.
    $pack = app_path('Modules/Platform/Packs/generic');
    $rule = collect(require "{$pack}/automation.php")->firstWhere('key', 'billing.overdue_reminders');
    $withParams = fn (array $items): array => array_map(fn (array $item): array => ['params' => [], ...$item], $items);
    AutomationRule::factory()->create([...$rule, 'conditions' => $withParams($rule['conditions']), 'steps' => $withParams($rule['steps'])]);
    MessageTemplate::factory()->create(collect(require "{$pack}/templates.php")->firstWhere('key', 'invoice_overdue'));

    $this->accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $this->actingAs($this->accounts);

    // Issued on 18 September in Sydney, so due on Friday 2 October. The clock
    // goes forward on Sunday 4 October.
    $this->travelTo('2026-09-18 01:00:00');
    $this->issue = fn (?Deal $deal = null): Invoice => app(IssueInvoice::class)->handle(null, MoneyFixtures::invoice($deal));
    $this->sweepAt = function (string $utc): void {
        $this->travelTo($utc);
        $this->artisan('automation:sweep')->assertSuccessful();
    };
    $this->reminders = fn (): int => CustomerMessage::query()->where('template_key', 'invoice_overdue')->where('status', MessageStatus::Sent)->count();
    $this->alerts = fn (): int => staffAlerts(AlertInvoiceOverdue::TYPE)->count();
    $this->waiting = fn (): int => ScheduledAction::query()->where('status', ScheduledActionStatus::Pending)->count();
});

it('marks an unpaid invoice overdue the day after it was due, in the time of the business', function () {
    $invoice = ($this->issue)();
    expect($invoice->due_date)->toStartWith('2026-10-02');

    ($this->sweepAt)('2026-10-02 13:59:59');
    expect($invoice->refresh()->overdue_at)->toBeNull();

    ($this->sweepAt)('2026-10-02 14:00:30');
    ($this->sweepAt)('2026-10-02 14:01:30');

    expect($invoice->refresh())
        ->overdue_at->toDateTimeString()->toBe('2026-10-02 14:00:30')
        ->status->toBe(InvoiceStatus::Issued)
        ->and(app(InvoiceStates::class)->label($invoice))->toBe('Overdue')
        ->and(Activity::query()->where('type', 'billing.invoice_overdue')->count())->toBe(1)
        ->and(($this->reminders)())->toBe(0);
});

it('reminds the customer and tells accounts after 3, 7 and 14 days, at 9 in the morning', function () {
    $invoice = ($this->issue)();

    ($this->sweepAt)('2026-10-04 21:59:59');
    expect([($this->reminders)(), ($this->alerts)()])->toBe([0, 0]);

    foreach (['2026-10-04 22:00:30', '2026-10-08 22:00:30', '2026-10-15 22:00:30'] as $index => $time) {
        ($this->sweepAt)($time);
        ($this->sweepAt)($time);
        expect([($this->reminders)(), ($this->alerts)()])->toBe([$index + 1, $index + 1]);
    }

    expect(CustomerMessage::query()->latest('id')->firstOrFail())
        ->to_address->toBe($invoice->contact->email)
        ->body->toContain($invoice->number)->toContain('$100.00')->not->toContain('{{')
        ->and(($this->waiting)())->toBe(0);
});

it('sends only the latest reminder that is due after an outage', function () {
    ($this->issue)();

    ($this->sweepAt)('2026-10-10 00:00:00');

    expect([($this->reminders)(), ($this->alerts)(), ($this->waiting)()])->toBe([1, 1, 2])
        ->and(Invoice::query()->sole()->overdue_at)->not->toBeNull();
});

it('stops when the invoice is paid', function () {
    $invoice = ($this->issue)();
    ($this->sweepAt)('2026-10-04 22:00:30');

    $this->post(route('payments.store', $invoice), ['amount' => '100', 'method' => 'cash', 'date' => '2026-10-05', 'send_receipt' => false])->assertSessionHasNoErrors();
    ($this->sweepAt)('2026-10-20 00:00:00');

    expect([($this->reminders)(), ($this->alerts)(), ($this->waiting)()])->toBe([1, 1, 0])
        ->and(app(InvoiceStates::class)->label($invoice->refresh()))->toBe('Paid');
});

it('goes on for what is left of a partly paid invoice', function () {
    $invoice = ($this->issue)();
    ($this->sweepAt)('2026-10-04 22:00:30');

    $this->post(route('payments.store', $invoice), ['amount' => '40', 'method' => 'cash', 'date' => '2026-10-05', 'send_receipt' => false])->assertSessionHasNoErrors();
    ($this->sweepAt)('2026-10-08 22:00:30');

    expect(app(InvoiceStates::class)->label($invoice->refresh()))->toBe('Overdue - partly paid')
        ->and(CustomerMessage::query()->latest('id')->firstOrFail()->body)->toContain('$60.00');
});

it('stops when the invoice is voided', function () {
    $invoice = ($this->issue)();

    $this->post(route('invoices.void', $invoice), ['reason' => 'Wrong customer'])->assertSessionHasNoErrors();
    ($this->sweepAt)('2026-10-20 00:00:00');

    expect($invoice->refresh()->overdue_at)->toBeNull()
        ->and([($this->reminders)(), ($this->alerts)(), ($this->waiting)()])->toBe([0, 0, 0]);
});

it('does not start again after a payment was undone', function () {
    $invoice = ($this->issue)();
    $this->post(route('payments.store', $invoice), ['amount' => '100', 'method' => 'cash', 'date' => '2026-09-18', 'send_receipt' => false])->assertSessionHasNoErrors();
    $this->post(route('payments.reverse', Payment::query()->sole()), ['reason' => 'Wrong invoice'])->assertSessionHasNoErrors();

    ($this->sweepAt)('2026-10-20 00:00:00');

    expect($invoice->refresh()->status)->toBe(InvoiceStatus::Issued)
        ->and([($this->reminders)(), ($this->alerts)()])->toBe([0, 0]);
});

it('tells accounts when the customer cannot be reminded', function () {
    $deal = Deal::factory()->create(['title' => 'Two tyres']);
    $deal->contact->update(['email' => null, 'email_normalized' => null]);
    ($this->issue)($deal);

    ($this->sweepAt)('2026-10-04 22:00:30');

    expect(($this->reminders)())->toBe(0)
        ->and(CustomerMessage::query()->exists())->toBeFalse()
        ->and(staffAlerts(AlertInvoiceOverdue::TYPE)->sole()->data['body'])
        ->toContain('Two tyres: A$100.00 was due on 2026-10-02')
        ->toEndWith('The customer has no email address, so the CRM cannot send a reminder.');
});

it('alerts the people who manage every invoice', function () {
    foreach ([DefaultRole::Admin, DefaultRole::Manager, DefaultRole::Agent, DefaultRole::FieldTechnician] as $role) {
        $users[$role->value] = MoneyFixtures::user($role)->id;
    }
    MoneyFixtures::user(DefaultRole::Accounts)->forceFill(['deactivated_at' => now()])->save();
    ($this->issue)();

    ($this->sweepAt)('2026-10-04 22:00:30');

    expect(alertedUsers(AlertInvoiceOverdue::TYPE))->toEqualCanonicalizing([$this->accounts->id, $users['admin']]);
});

it('notes only once that an invoice is overdue', function () {
    Event::fake([InvoiceOverdue::class]);
    $invoice = ($this->issue)();

    app(MarkInvoiceOverdue::class)->handle($invoice);
    $this->travel(1)->day();
    app(MarkInvoiceOverdue::class)->handle($invoice);

    expect($invoice->refresh()->overdue_at->toDateTimeString())->toBe('2026-09-18 01:00:00');
    Event::assertDispatchedTimes(InvoiceOverdue::class, 1);
});

it('never marks an invoice nobody owes overdue', function (InvoiceStatus $status, string $balance) {
    $invoice = MoneyFixtures::issuedInvoice();
    $invoice->update(['status' => $status, 'balance_due' => $balance]);

    app(MarkInvoiceOverdue::class)->handle($invoice);

    expect($invoice->refresh()->overdue_at)->toBeNull();
})->with([
    'paid' => [InvoiceStatus::Paid, '0'],
    'void' => [InvoiceStatus::Void, '0'],
    'draft' => [InvoiceStatus::Draft, '100'],
]);
