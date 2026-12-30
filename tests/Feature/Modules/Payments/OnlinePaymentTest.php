<?php

use App\Models\User;
use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Payments\Actions\AcknowledgeRefund;
use App\Modules\Payments\Actions\HandleGatewayEvent;
use App\Modules\Payments\Actions\RecordManualPayment;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Data\Settings\OnlinePaymentSettings;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Actions\SetModuleEnabled;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Payments\Fixtures\FakeGateway;

beforeEach(function () {
    MoneyFixtures::business();
    Mail::fake();
    MessageTemplate::factory()->create(['key' => 'payment_receipt']);
    $this->gateway = FakeGateway::register();
    $this->accounts = MoneyFixtures::user(DefaultRole::Accounts);
    $this->invoice = MoneyFixtures::issuedInvoice();
    $this->link = MoneyFixtures::link($this->invoice);
    $this->checkout = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id]);
});

/**
 * The alerts of a user, by type.
 *
 * @return list<string>
 */
function alertTypes(User $user): array
{
    return $user->notifications()->get()->pluck('data.type_key')->sort()->values()->all();
}

function gatewayEvent(GatewayEventType $type, PaymentCheckout $checkout, ?string $paymentId = 'payment_1', string $amount = '100.0000', ?string $currency = 'AUD'): bool
{
    return app(HandleGatewayEvent::class)->handle(FakeGateway::event($type, $checkout, $paymentId, $amount, $currency));
}

it('sends the customer to the page of the provider', function () {
    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => 'testing', 'amount' => '100.00'])->assertRedirectContains('https://pay.example.test/');

    $checkout = PaymentCheckout::query()->latest('id')->first();
    expect($checkout)
        ->status->toBe(CheckoutStatus::Open)
        ->external_id->toBe("checkout_{$checkout->id}")
        ->amount->storageValue()->toBe('100.0000')
        ->and($this->gateway->requests[0])
        ->successUrl->toBe($this->link->url()."?checkout={$checkout->id}")
        ->cancelUrl->toBe($this->link->url())
        ->and($this->invoice->refresh()->amount_paid->isZero())->toBeTrue();
});

it('refuses an amount it cannot take', function (string $amount, array $settings, string $processing) {
    app(UpdateSettings::class)->handle(null, OnlinePaymentSettings::class, $settings);
    PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id, 'status' => CheckoutStatus::Processing, 'amount' => $processing]);

    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => 'testing', 'amount' => $amount])
        ->assertRedirect($this->link->url())
        ->assertSessionHasErrors('amount');

    expect($this->gateway->requests)->toBe([]);
})->with([
    'above the balance' => ['100.01', [], '0'],
    'above what is left while a payment is on its way' => ['60.01', [], '40'],
    'below the least part' => ['19.99', ['minimum_partial_amount' => '20'], '0'],
    'a part when parts are off' => ['50', ['allow_partial' => false], '0'],
    'below the minimum of the provider' => ['0.49', [], '0'],
    'zero' => ['0', [], '0'],
]);

it('starts no payment by staff, on a settled invoice or with an unknown provider', function (Closure $change, string $gateway) {
    $change($this);

    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => $gateway, 'amount' => '100'])->assertSessionHasErrors('payment');

    expect($this->gateway->requests)->toBe([]);
})->with([
    'staff' => [fn ($test) => $test->actingAs($test->accounts), 'testing'],
    'paid' => [fn ($test) => $test->invoice->update(['status' => InvoiceStatus::Paid, 'balance_due' => '0.0000']), 'testing'],
    'unknown provider' => [fn () => null, 'other'],
    'provider that is off' => [fn ($test) => $test->gateway->isAvailable = false, 'testing'],
]);

it('charges nothing when the provider cannot be reached', function () {
    $this->gateway->isDown = true;

    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => 'testing', 'amount' => '100'])->assertSessionHasErrors('payment');

    expect(PaymentCheckout::query()->latest('id')->first()->status)->toBe(CheckoutStatus::Failed);
});

it('stops the page when the invoice is voided while it is prepared', function () {
    $this->gateway->whileStarting = fn () => app(VoidInvoice::class)->handle(null, $this->invoice, 'Mistake');

    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => 'testing', 'amount' => '100'])->assertSessionHasErrors('payment');

    $checkout = PaymentCheckout::query()->latest('id')->first();
    expect($checkout->status)->toBe(CheckoutStatus::Expired)
        ->and($this->gateway->expired)->toContain($checkout->external_id);
});

it('records a payment once, however often the provider reports it', function () {
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);

    expect(Payment::query()->sole())->amount->storageValue()->toBe('100.0000')->checkout_id->toBe($this->checkout->id)
        ->and($this->checkout->refresh()->status)->toBe(CheckoutStatus::Completed)
        ->and($this->invoice->refresh())->status->toBe(InvoiceStatus::Paid)->amount_paid->storageValue()->toBe('100.0000')
        ->and(CustomerMessage::query()->count())->toBe(1)
        ->and(alertTypes($this->accounts))->toBe(['billing.invoice_paid']);
});

it('ends where it should when events come in the wrong order', function (array $events, CheckoutStatus $status, int $payments) {
    foreach ($events as $event) {
        gatewayEvent($event, $this->checkout);
    }

    expect($this->checkout->refresh()->status)->toBe($status)
        ->and(Payment::query()->count())->toBe($payments)
        ->and($this->invoice->refresh()->status)->toBe($payments === 1 ? InvoiceStatus::Paid : InvoiceStatus::Issued);
})->with([
    'pending after success' => [[GatewayEventType::PaymentSucceeded, GatewayEventType::PaymentPending], CheckoutStatus::Completed, 1],
    'expired after success' => [[GatewayEventType::PaymentSucceeded, GatewayEventType::CheckoutExpired], CheckoutStatus::Completed, 1],
    'failed after success' => [[GatewayEventType::PaymentSucceeded, GatewayEventType::PaymentFailed], CheckoutStatus::Completed, 1],
    'success after expiry' => [[GatewayEventType::CheckoutExpired, GatewayEventType::PaymentSucceeded], CheckoutStatus::Completed, 1],
    'success after failure' => [[GatewayEventType::PaymentFailed, GatewayEventType::PaymentSucceeded], CheckoutStatus::Completed, 1],
    'pending after failure' => [[GatewayEventType::PaymentFailed, GatewayEventType::PaymentPending], CheckoutStatus::Failed, 0],
    'pending, then failed' => [[GatewayEventType::PaymentPending, GatewayEventType::PaymentFailed], CheckoutStatus::Failed, 0],
    'expired' => [[GatewayEventType::CheckoutExpired], CheckoutStatus::Expired, 0],
]);

it('records money for a void invoice without reviving it, and alerts accounts', function () {
    app(VoidInvoice::class)->handle(null, $this->invoice, 'Mistake');
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);

    expect($this->invoice->refresh())
        ->status->toBe(InvoiceStatus::Void)
        ->amount_paid->storageValue()->toBe('100.0000')
        ->balance_due->storageValue()->toBe('-100.0000')
        ->and(CustomerMessage::query()->count())->toBe(0)
        ->and(alertTypes($this->accounts))->toBe(['billing.overpayment']);
});

it('records a second payment as too much paid', function () {
    $second = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id]);
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout, 'payment_1');
    gatewayEvent(GatewayEventType::PaymentSucceeded, $second, 'payment_2');

    expect($this->invoice->refresh())
        ->status->toBe(InvoiceStatus::Paid)
        ->balance_due->storageValue()->toBe('-100.0000')
        ->and(alertTypes($this->accounts))->toBe(['billing.invoice_paid', 'billing.overpayment']);
});

it('stops the open pages of an invoice that is settled another way', function (Closure $settle) {
    $settle($this);

    expect($this->gateway->expired)->toBe([$this->checkout->external_id])
        ->and($this->checkout->refresh()->status)->toBe(CheckoutStatus::Expired);
})->with([
    'void' => [fn ($test) => app(VoidInvoice::class)->handle(null, $test->invoice, 'Mistake')],
    'paid by bank transfer' => [fn ($test) => app(RecordManualPayment::class)->handle(null, $test->invoice, new PaymentEntry('100', 'bank_transfer', now()->toDateString()))],
]);

it('takes no money in another currency, or without its id', function (?string $paymentId, ?string $currency) {
    expect(fn () => gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout, $paymentId, currency: $currency))->toThrow(UnexpectedValueException::class);

    expect(Payment::query()->count())->toBe(0)->and($this->checkout->refresh()->status)->toBe(CheckoutStatus::Open);
})->with(['other currency' => ['payment_1', 'USD'], 'no id' => [null, 'AUD']]);

it('ignores events about something else', function () {
    $foreign = PaymentCheckout::factory()->make(['invoice_id' => $this->invoice->id, 'external_id' => 'checkout_of_a_shop']);

    expect(gatewayEvent(GatewayEventType::PaymentSucceeded, $foreign))->toBeFalse()
        ->and(app(HandleGatewayEvent::class)->handle(FakeGateway::refundEvent('payment_of_a_shop')))->toBeFalse()
        ->and(Payment::query()->count())->toBe(0);
});

it('stores a refund once, alerts accounts and leaves the balance', function () {
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);
    $handle = app(HandleGatewayEvent::class);

    $handle->handle(FakeGateway::refundEvent('payment_1'));
    $handle->handle(FakeGateway::refundEvent('payment_1'));

    $refund = PaymentRefund::query()->sole();
    expect($refund)->amount->storageValue()->toBe('40.0000')->failed_at->toBeNull()
        ->and($this->invoice->refresh())->status->toBe(InvoiceStatus::Paid)->balance_due->isZero()->toBeTrue()
        ->and(alertTypes($this->accounts))->toBe(['billing.invoice_paid', 'payments.refund_detected']);

    app(AcknowledgeRefund::class)->handle($this->accounts, $refund);
    $handle->handle(FakeGateway::refundEvent('payment_1', hasFailed: true));

    // Accounts confirmed a refund that did not happen after all.
    expect($refund->refresh())->failed_at->not->toBeNull()->acknowledged_at->toBeNull()
        ->and(count(alertTypes($this->accounts)))->toBe(3);
});

it('does not turn a failed refund back into one that worked', function () {
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);
    $handle = app(HandleGatewayEvent::class);

    $handle->handle(FakeGateway::refundEvent('payment_1', hasFailed: true));
    $handle->handle(FakeGateway::refundEvent('payment_1'));

    expect(PaymentRefund::query()->sole()->failed_at)->not->toBeNull();
});

it('shows the customer the state of the payment they come back from', function (CheckoutStatus $status, ?string $state) {
    $this->checkout->update(['status' => $status]);

    $this->get($this->link->url()."?checkout={$this->checkout->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('payments.checkout.state', $state));
})->with([
    'open' => [CheckoutStatus::Open, 'confirming'],
    'on its way' => [CheckoutStatus::Processing, 'processing'],
    'failed' => [CheckoutStatus::Failed, 'failed'],
]);

it('records the payment when the customer comes back before the webhook', function () {
    $this->gateway->onReturn = FakeGateway::event(GatewayEventType::PaymentSucceeded, $this->checkout);

    $this->get($this->link->url()."?checkout={$this->checkout->id}")
        ->assertInertia(fn (Assert $page) => $page->where('payments.checkout.state', 'received')->where('invoice.isPaid', true)->where('payments.options', [])->has('payments.received', 1));
    gatewayEvent(GatewayEventType::PaymentSucceeded, $this->checkout);

    expect(Payment::query()->count())->toBe(1);
});

it('says nothing about the payment of another invoice', function () {
    $foreign = PaymentCheckout::factory()->create(['status' => CheckoutStatus::Processing]);

    $this->get($this->link->url()."?checkout={$foreign->id}")
        ->assertInertia(fn (Assert $page) => $page->where('payments.checkout', null)->where('payments.processing', null));
});

it('shows the customer nothing internal', function () {
    Payment::factory()->create(['invoice_id' => $this->invoice->id, 'note' => 'Secret note', 'amount' => '10.0000', 'recorded_by' => $this->accounts->id]);

    $props = $this->get($this->link->url())->assertOk()->inertiaPage()['props'];
    $page = json_encode([$props['invoice'], $props['payments']]);

    expect($page)->not->toContain('37.13')->not->toContain('Secret note')->not->toContain('"id"')->not->toContain('cost')
        ->not->toContain($this->accounts->name);
});

it('takes no online payment while Payments is switched off', function () {
    app(SetModuleEnabled::class)->handle(null, 'accounting', false);
    app(SetModuleEnabled::class)->handle(null, 'payments', false);

    $this->post(route('payments.public.pay', $this->link->token), ['gateway' => 'testing', 'amount' => '100']);
    $this->get($this->link->url())->assertOk()->assertInertia(fn (Assert $page) => $page->where('payments', null));

    expect($this->gateway->requests)->toBe([]);
});
