<?php

use App\Modules\Automation\Enums\ScheduledActionStatus;
use App\Modules\Automation\Models\ScheduledAction;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Jobs\SendPaymentReceipt;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Actions\SendCustomerMessage;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Actions\IssuePublicLink;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

beforeEach(function () {
    MoneyFixtures::business(timezone: 'Australia/Sydney');
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'payment_receipt', 'subject' => 'Received {{payment.amount}}']);
    // The next day in Sydney.
    $this->travelTo('2026-06-15 20:00:00');
    $this->user = MoneyFixtures::user(DefaultRole::Accounts);
    $this->invoice = MoneyFixtures::issuedInvoice();
    $this->actingAs($this->user);
});

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function paymentForm(string $amount = '100', array $values = []): array
{
    return ['amount' => $amount, 'method' => 'bank_transfer', 'date' => '2026-06-16', 'reference' => null, 'note' => null, 'send_receipt' => true, ...$values];
}

it('settles an invoice in parts and sends one receipt for each', function () {
    $reminder = ScheduledAction::factory()->forSubject($this->invoice)->create();

    $this->post(route('payments.store', $this->invoice), paymentForm('40', ['reference' => ' TX-1 ']))->assertRedirect(route('invoices.show', $this->invoice))->assertSessionHasNoErrors();

    expect($this->invoice->refresh())
        ->status->toBe(InvoiceStatus::PartiallyPaid)
        ->amount_paid->storageValue()->toBe('40.0000')
        ->balance_due->storageValue()->toBe('60.0000')
        ->paid_at->toBeNull()
        ->and($reminder->refresh()->status)->toBe(ScheduledActionStatus::Pending)
        ->and(Payment::query()->sole())->reference->toBe('TX-1')->recorded_by->toBe($this->user->id);

    $this->post(route('payments.store', $this->invoice), paymentForm('60'))->assertSessionHasNoErrors();

    expect($this->invoice->refresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->balance_due->isZero()->toBeTrue()
        ->and($this->invoice->paid_at->toIso8601String())->toBe('2026-06-16T02:00:00+00:00')
        ->and($reminder->refresh()->status)->toBe(ScheduledActionStatus::Cancelled)
        ->and(CustomerMessage::query()->orderBy('id')->pluck('subject')->all())->toBe(['Received A$40.00', 'Received A$60.00']);
});

it('refuses a payment that cannot be right', function (array $form, string $field) {
    $this->post(route('payments.store', $this->invoice), [...paymentForm(), ...$form])->assertSessionHasErrors($field);

    expect(Payment::query()->count())->toBe(0)->and($this->invoice->refresh()->amount_paid->isZero())->toBeTrue();
})->with([
    'nothing' => [['amount' => '0'], 'amount'],
    'below zero' => [['amount' => '-5'], 'amount'],
    'above the balance' => [['amount' => '100.01'], 'amount'],
    'three decimals' => [['amount' => '1.005'], 'amount'],
    'in words' => [['amount' => 'ten'], 'amount'],
    'tomorrow in Sydney' => [['date' => '2026-06-17'], 'date'],
    'no such day' => [['date' => '2026-02-30'], 'date'],
    'an online payment by hand' => [['method' => 'online'], 'method'],
]);

it('takes a payment only for an invoice that is owed', function (Closure $make) {
    $this->post(route('payments.store', $make()), paymentForm())->assertSessionHasErrors('invoice');

    expect(Payment::query()->count())->toBe(0);
})->with([
    'draft' => [fn () => MoneyFixtures::invoice()],
    'paid' => [fn () => tap(MoneyFixtures::issuedInvoice())->update(['status' => InvoiceStatus::Paid])],
    'void' => [fn () => Invoice::factory()->issued()->totalling('100.0000')->void()->create()],
    'discarded' => [fn () => Invoice::factory()->discarded()->create()],
]);

it('sends no receipt when the box is off', function () {
    $this->post(route('payments.store', $this->invoice), paymentForm('100', ['send_receipt' => false]))->assertSessionHasNoErrors();

    expect(CustomerMessage::query()->count())->toBe(0);
});

it('sends one receipt when the job runs twice', function () {
    Queue::fake([SendPaymentReceipt::class]);
    $this->post(route('payments.store', $this->invoice), paymentForm());
    $job = Queue::pushed(SendPaymentReceipt::class)->sole();

    $job->handle(app(SendCustomerMessage::class), app(IssuePublicLink::class));
    $job->handle(app(SendCustomerMessage::class), app(IssuePublicLink::class));

    expect(CustomerMessage::query()->count())->toBe(1);
});

it('undoes a payment and goes back to what is owed', function (bool $wasSent, InvoiceStatus $status) {
    $this->invoice->update(['sent_at' => $wasSent ? now() : null]);
    $this->post(route('payments.store', $this->invoice), paymentForm('30'));
    $this->post(route('payments.store', $this->invoice), paymentForm('70'));
    [$first, $second] = Payment::query()->orderBy('id')->get()->all();

    $this->post(route('payments.reverse', $second), ['reason' => ' '])->assertSessionHasErrors('reason');
    $this->post(route('payments.reverse', $second), ['reason' => 'Other customer'])->assertSessionHasNoErrors();

    expect($second->refresh())->status->toBe(PaymentStatus::Reversed)->reverse_reason->toBe('Other customer')->reversed_by->toBe($this->user->id)
        ->and($this->invoice->refresh())
        ->status->toBe(InvoiceStatus::PartiallyPaid)
        ->balance_due->storageValue()->toBe('70.0000')
        ->paid_at->toBeNull();

    $this->post(route('payments.reverse', $second), ['reason' => 'Again'])->assertSessionHasErrors('payment');
    $this->post(route('payments.reverse', $first), ['reason' => 'Also wrong'])->assertSessionHasNoErrors();

    expect($this->invoice->refresh())->status->toBe($status)->balance_due->storageValue()->toBe('100.0000')->amount_paid->isZero()->toBeTrue();
})->with(['sent' => [true, InvoiceStatus::Sent], 'not sent' => [false, InvoiceStatus::Issued]]);

it('does not undo an online payment', function () {
    $payment = Payment::factory()->online()->create(['invoice_id' => $this->invoice->id]);

    $this->post(route('payments.reverse', $payment), ['reason' => 'Mistake'])->assertSessionHasErrors('payment');

    expect($payment->refresh()->status)->toBe(PaymentStatus::Succeeded);
});

it('lets each role record payments where it may', function (DefaultRole $role, array $allowed) {
    $user = MoneyFixtures::user($role);
    $invoices = MoneyFixtures::spread($user, fn (Deal $deal): Invoice => MoneyFixtures::issuedInvoice($deal));

    foreach ($invoices as $key => $invoice) {
        $this->actingAs($user)->post(route('payments.store', $invoice), paymentForm())->assertStatus(in_array($key, $allowed, true) ? 302 : 403);
    }

    expect(Payment::query()->count())->toBe(count($allowed));
})->with([
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other']],
    'manager' => [DefaultRole::Manager, ['own', 'team']],
    'agent' => [DefaultRole::Agent, []],
    'field technician' => [DefaultRole::FieldTechnician, []],
]);

it('lets only accounts and admins undo payments and confirm refunds', function (DefaultRole $role, bool $isAllowed) {
    $payment = Payment::factory()->create(['invoice_id' => $this->invoice->id]);
    $refund = PaymentRefund::factory()->create(['payment_id' => Payment::factory()->online()->create(['invoice_id' => $this->invoice->id])->id]);
    $user = MoneyFixtures::user($role);
    $this->invoice->update(['owner_id' => $user->id]);

    $this->actingAs($user)->post(route('payments.reverse', $payment), ['reason' => 'Mistake'])->assertStatus($isAllowed ? 302 : 403);
    $this->post(route('payments.refunds.acknowledge', $refund))->assertStatus($isAllowed ? 302 : 403);

    expect($payment->refresh()->status)->toBe($isAllowed ? PaymentStatus::Reversed : PaymentStatus::Succeeded)
        ->and($refund->refresh()->acknowledged_by)->toBe($isAllowed ? $user->id : null);
})->with([
    'admin' => [DefaultRole::Admin, true],
    'accounts' => [DefaultRole::Accounts, true],
    'manager' => [DefaultRole::Manager, false],
    'agent' => [DefaultRole::Agent, false],
]);

it('needs to see the invoice to undo its payment', function () {
    $payment = Payment::factory()->create(['invoice_id' => $this->invoice->id]);
    $user = userWithPermissions([Payment::REVERSE_PERMISSION, PaymentRefund::ACKNOWLEDGE_PERMISSION, Invoice::VIEW_PERMISSION.'.own']);

    $this->actingAs($user)->post(route('payments.reverse', $payment), ['reason' => 'Mistake'])->assertForbidden();
});
