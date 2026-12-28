<?php

use App\Models\User;
use App\Modules\Billing\Actions\VoidCreditNote;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Payments\Actions\HandleGatewayEvent;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Actions\ReversePayment;
use App\Modules\Payments\Actions\SendRefundToGateway;
use App\Modules\Payments\Contracts\RefundRefused;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Data\RefundRequest;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Jobs\FinishRefund;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Pipelines\Models\Deal;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Payments\Fixtures\FakeGateway;

/*
| Money given back (DES-0023): by hand, at the gateway from the CRM, and at
| the gateway's own dashboard, with and without a credit note. The gateway is
| a fake one.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Mail::fake();
    Storage::fake('local');
    $this->gateway = FakeGateway::register();
    $this->accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $this->invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']]);
});

/**
 * The invoice of the test, paid in full online.
 */
function paidOnline(): Payment
{
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => test()->invoice->id, 'amount' => '110.0000']);
    app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout, amount: '110.0000'));
    test()->invoice->refresh();

    return Payment::query()->sole();
}

/**
 * The invoice of the test, paid in full by bank transfer.
 */
function paidByTransfer(string $amount = '110'): Payment
{
    return app(RecordManualPayment::class)->handle(null, test()->invoice, new PaymentEntry($amount, 'bank_transfer', now()->toDateString(), sendReceipt: false));
}

/**
 * @return list<string>
 */
function refundAlerts(User $user): array
{
    return $user->notifications()->get()->where('data.type_key', 'payments.refund_detected')->pluck('data.title')->values()->all();
}

it('gives back online what a credit note took off', function () {
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');

    $this->actingAs($this->accounts)
        ->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online'])
        ->assertRedirect(route('invoices.show', $this->invoice))->assertSessionHasNoErrors();

    $refund = PaymentRefund::query()->sole();
    expect($this->gateway->refundRequests)->toHaveCount(1)
        ->and($this->gateway->refundRequests[0])->paymentExternalId->toBe('payment_1')->reference->toBe((string) $refund->id)
        ->amount->storageValue()->toBe('44.0000')->idempotencyKey->not->toBeEmpty()
        ->and($refund)->external_id->toBe("refund_{$refund->id}")->requested_by->toBe($this->accounts->id)->isPending()->toBeFalse()
        ->and($this->invoice->refresh())->refunded_total->storageValue()->toBe('44.0000')->balance_due->isZero()->toBeTrue()->status->toBe(InvoiceStatus::Paid)
        ->and(refundAlerts($this->accounts))->toBe([]);

    // The provider reports it too, which changes nothing.
    app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_1', "refund_{$refund->id}", '44.0000', reference: (string) $refund->id));
    expect(PaymentRefund::query()->count())->toBe(1)->and(refundAlerts($this->accounts))->toBe([]);
});

it('records money that was given back another way', function () {
    $payment = paidByTransfer();
    MoneyFixtures::credit($this->invoice, '110');

    $this->actingAs($this->accounts)
        ->post(route('payments.refund', $payment), ['amount' => '110', 'method' => 'cash', 'date' => now()->toDateString(), 'reference' => 'Till 2'])
        ->assertSessionHasNoErrors();

    expect(PaymentRefund::query()->sole())->method->toBe(PaymentMethod::Cash)->reference->toBe('Till 2')->gateway->toBeNull()
        ->and($this->invoice->refresh())->status->toBe(InvoiceStatus::Credited)->balance_due->isZero()->toBeTrue()
        ->and($this->gateway->refundRequests)->toBe([]);

    $panel = $this->get(route('invoices.show', $this->invoice))->inertiaProps('panels.0.props');
    expect($panel['payments'][0])->canReverse->toBeFalse()->refund->toBeNull()
        ->and($panel['payments'][0]['refunds'][0])->method->toBe('Cash')->canUndo->toBeTrue()->canAcknowledge->toBeFalse();
});

it('refuses a refund that is not owed', function (?string $credit, array $entry, string $key) {
    $payment = paidOnline();

    if ($credit !== null) {
        MoneyFixtures::credit($this->invoice, $credit);
    }

    $this->actingAs($this->accounts)
        ->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online', ...$entry])
        ->assertSessionHasErrors($key);

    expect(PaymentRefund::query()->count())->toBe(0)->and($this->gateway->refundRequests)->toBe([]);
})->with([
    'without a credit note' => [null, [], 'payment'],
    'more than was credited' => ['40', [], 'amount'],
    'nothing' => ['44', ['amount' => '0'], 'amount'],
    'a part of a cent' => ['44', ['amount' => '1.005'], 'amount'],
    'an unknown way' => ['44', ['method' => 'barter'], 'method'],
    'by hand without a date' => ['44', ['method' => 'cash'], 'date'],
    'by hand in the future' => ['44', ['method' => 'cash', 'date' => '2999-01-01'], 'date'],
]);

it('gives back no more of a payment than it was', function () {
    $first = paidByTransfer('10');
    paidByTransfer('100');
    MoneyFixtures::credit($this->invoice, '55');
    $this->actingAs($this->accounts);
    $refund = fn (string $amount) => $this->post(route('payments.refund', $first), ['amount' => $amount, 'method' => 'cash', 'date' => now()->toDateString()]);

    $refund('10.01')->assertSessionHasErrors('amount');
    $refund('4')->assertSessionHasNoErrors();
    $refund('6.01')->assertSessionHasErrors('amount');
    $refund('6')->assertSessionHasNoErrors();

    expect($this->invoice->refresh())->balance_due->storageValue()->toBe('-45.0000')->refunded_total->storageValue()->toBe('10.0000');
});

it('gives back what was paid on a void invoice', function () {
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id]);
    app(VoidInvoice::class)->handle(null, $this->invoice, 'Mistake');
    app(HandleGatewayEvent::class)->handle(FakeGateway::event(GatewayEventType::PaymentSucceeded, $checkout, amount: '110.0000'));

    $this->actingAs($this->accounts)->post(route('payments.refund', Payment::query()->sole()), ['amount' => '110', 'method' => 'online'])->assertSessionHasNoErrors();

    expect($this->invoice->refresh())->status->toBe(InvoiceStatus::Void)->balance_due->isZero()->toBeTrue();
});

it('says why the provider refused, and still owes the money', function () {
    Queue::fake([FinishRefund::class]);
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->gateway->whileRefunding = fn () => throw new RefundRefused('There is not enough money in the account.');

    $this->actingAs($this->accounts)
        ->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online'])
        ->assertSessionHasErrors(['payment' => 'There is not enough money in the account.']);

    expect(PaymentRefund::query()->sole())->failed_at->not->toBeNull()->failure_reason->toContain('not enough')
        ->and($this->invoice->refresh())->balance_due->storageValue()->toBe('-44.0000')->refunded_total->isZero()->toBeTrue()
        // The person who tried saw it.
        ->and(refundAlerts($this->accounts))->toBe([]);

    $this->gateway->whileRefunding = null;
    $this->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online'])->assertSessionHasNoErrors();
    expect($this->gateway->refundRequests)->toHaveCount(2)
        ->and($this->gateway->refundRequests[0]->idempotencyKey)->not->toBe($this->gateway->refundRequests[1]->idempotencyKey);
});

it('asks again with the same key when the provider gives no answer', function () {
    Queue::fake([FinishRefund::class]);
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->gateway->whileRefunding = fn () => throw new RuntimeException('No answer.');
    $this->actingAs($this->accounts);

    $this->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online'])->assertSessionHasNoErrors();

    $refund = PaymentRefund::query()->sole();
    Queue::assertPushed(FinishRefund::class, fn (FinishRefund $job): bool => $job->refundId === $refund->id);
    expect($refund->isPending())->toBeTrue();
    // It counts already, so nobody can give the money back twice.
    $this->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online'])->assertSessionHasErrors('payment');

    $this->gateway->whileRefunding = null;
    (new FinishRefund($refund->id))->handle(app(SendRefundToGateway::class));
    (new FinishRefund($refund->id))->handle(app(SendRefundToGateway::class));

    expect($refund->refresh())->isPending()->toBeFalse()->failed_at->toBeNull()
        ->and($this->gateway->refundRequests)->toHaveCount(2)
        ->and($this->gateway->refundRequests[0]->idempotencyKey)->toBe($this->gateway->refundRequests[1]->idempotencyKey);
});

it('gives up in the end, and takes the refund back in when it was made after all', function () {
    Queue::fake([FinishRefund::class]);
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->gateway->whileRefunding = fn () => throw new RuntimeException('No answer.');
    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online']);
    $refund = PaymentRefund::query()->sole();

    (new FinishRefund($refund->id))->failed();

    expect($refund->refresh())->failed_at->not->toBeNull()->failure_reason->toContain('Look there first')->acknowledged_at->toBeNull()
        ->and($this->invoice->refresh()->balance_due->storageValue())->toBe('-44.0000')
        ->and(refundAlerts($this->accounts))->toHaveCount(1);

    app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_1', 'refund_late', '44.0000', reference: (string) $refund->id));

    expect($refund->refresh())->failed_at->toBeNull()->external_id->toBe('refund_late')
        ->and(PaymentRefund::query()->count())->toBe(1)
        ->and($this->invoice->refresh()->balance_due->isZero())->toBeTrue();
});

it('knows its own refund when the webhook is faster than the answer', function (bool $hasFailed) {
    Queue::fake([FinishRefund::class]);
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->gateway->whileRefunding = fn (RefundRequest $request) => app(HandleGatewayEvent::class)
        ->handle(FakeGateway::refundEvent('payment_1', "refund_{$request->reference}", '44.0000', $hasFailed, reference: $request->reference));

    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online']);

    expect(PaymentRefund::query()->sole()->failed_at === null)->toBe(! $hasFailed)
        ->and($this->invoice->refresh()->balance_due->storageValue())->toBe($hasFailed ? '-44.0000' : '0.0000')
        ->and(refundAlerts($this->accounts))->toHaveCount($hasFailed ? 1 : 0);
})->with(['and it worked' => false, 'and it failed' => true]);

it('does not take a refund of another size for its own', function () {
    Queue::fake([FinishRefund::class]);
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->gateway->whileRefunding = fn () => throw new RuntimeException('No answer.');
    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online']);
    $pending = PaymentRefund::query()->sole();

    app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_1', 'refund_other', '5.0000', reference: (string) $pending->id));

    expect($pending->refresh()->isPending())->toBeTrue()->and(PaymentRefund::query()->count())->toBe(2);
});

it('owes the money again when a refund fails days later', function () {
    $payment = paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'online']);
    $refund = PaymentRefund::query()->sole();

    app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_1', (string) $refund->external_id, '44.0000', hasFailed: true));

    expect($this->invoice->refresh()->balance_due->storageValue())->toBe('-44.0000')
        ->and(refundAlerts($this->accounts))->toHaveCount(1);
});

it('counts a refund made at the provider once a credit note follows', function () {
    paidOnline();
    app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_1', amount: '44.0000'));

    expect($this->invoice->refresh())->status->toBe(InvoiceStatus::Paid)->balance_due->isZero()->toBeTrue()
        ->uncreditedRefunds()->storageValue()->toBe('44.0000');

    $creditNote = MoneyFixtures::credit($this->invoice, '44');

    expect($this->invoice->refresh())->balance_due->isZero()->toBeTrue()->uncreditedRefunds()->isZero()->toBeTrue()
        // The money is gone, so the credit note has to stay.
        ->and(fn () => app(VoidCreditNote::class)->handle(null, $creditNote, 'Mistake'))->toThrow(ValidationException::class, 'already got money back');
});

it('undoes a refund recorded by mistake, but not one made online', function () {
    $payment = paidByTransfer();
    MoneyFixtures::credit($this->invoice, '44');
    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '44', 'method' => 'cash', 'date' => now()->toDateString()]);
    $refund = PaymentRefund::query()->sole();

    expect(fn () => app(ReversePayment::class)->handle(null, $payment, 'Mistake'))->toThrow(ValidationException::class, 'given back');

    $this->post(route('payments.refunds.undo', $refund), ['reason' => 'Not paid yet'])->assertSessionHasNoErrors();
    expect($refund->refresh())->failure_reason->toBe('Not paid yet')
        ->and($this->invoice->refresh()->balance_due->storageValue())->toBe('-44.0000');
    $this->post(route('payments.refunds.undo', $refund), ['reason' => 'Again'])->assertSessionHasErrors('refund');

    $online = PaymentRefund::factory()->create(['payment_id' => $payment->id]);
    $this->post(route('payments.refunds.undo', $online), ['reason' => 'Mistake'])->assertSessionHasErrors('refund');
});

it('offers the ways that work for a payment', function () {
    paidOnline();
    MoneyFixtures::credit($this->invoice, '44');
    $this->actingAs($this->accounts);
    $offered = fn (): array => $this->get(route('invoices.show', $this->invoice))->inertiaProps('panels.0.props.payments.0.refund');

    expect($offered())->maximum->toBe('44.0000')->and($offered()['methods'][0])->toBe(['value' => 'online', 'label' => 'Online with Test card']);

    $this->gateway->isAvailable = false;
    expect(array_column($offered()['methods'], 'value'))->not->toContain('online');
    $this->post(route('payments.refund', Payment::query()->sole()), ['amount' => '44', 'method' => 'online'])->assertSessionHasErrors('method');
});

it('lets only accounts and administrators give money back', function (DefaultRole $role, array $allowed) {
    $user = MoneyFixtures::user($role);
    $payments = MoneyFixtures::spread($user, function (Deal $deal): Payment {
        $this->invoice = MoneyFixtures::taxedInvoice([['110.0000', '10.0000']], $deal);
        $payment = paidByTransfer();
        MoneyFixtures::credit($this->invoice, '44');

        return $payment;
    });
    $this->actingAs($user);

    foreach ($payments as $key => $payment) {
        $isAllowed = in_array($key, $allowed, true);
        $this->post(route('payments.refund', $payment), ['amount' => '4', 'method' => 'cash', 'date' => now()->toDateString()])->assertStatus($isAllowed ? 302 : 403);
        $refund = PaymentRefund::factory()->create(['payment_id' => $payment->id, 'gateway' => null, 'external_id' => null, 'method' => 'cash', 'amount' => '1.0000']);
        $this->post(route('payments.refunds.undo', $refund), ['reason' => 'Mistake'])->assertStatus($isAllowed ? 302 : 403);
    }
})->with([
    'admin' => [DefaultRole::Admin, ['own', 'team', 'other']],
    'accounts' => [DefaultRole::Accounts, ['own', 'team', 'other']],
    'manager' => [DefaultRole::Manager, []],
    'agent' => [DefaultRole::Agent, []],
]);

it('stops the open payment pages of an invoice that is credited', function () {
    $checkout = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id, 'status' => CheckoutStatus::Open, 'external_id' => 'checkout_open']);

    MoneyFixtures::credit($this->invoice, '10');

    expect($this->gateway->expired)->toBe(['checkout_open'])->and($checkout->refresh()->status)->toBe(CheckoutStatus::Expired);
});

it('tells the customer what they get back', function () {
    $payment = paidOnline();
    $link = MoneyFixtures::link($this->invoice);
    MoneyFixtures::credit($this->invoice, '110');

    expect($this->get($link->url())->inertiaProps('invoice.refundDue'))->toContain('110.00');

    $this->actingAs($this->accounts)->post(route('payments.refund', $payment), ['amount' => '110', 'method' => 'online']);
    $page = $this->get($link->url())->inertiaPage()['props'];

    expect($page['invoice'])->refundDue->toBeNull()->isCredited->toBeTrue()->refunded->toContain('110.00')
        ->and($page['payments']['refunds'])->toHaveCount(1)
        ->and(json_encode([$page['invoice'], $page['payments']]))->not->toContain('"id"')->not->toContain($this->accounts->name);
});
