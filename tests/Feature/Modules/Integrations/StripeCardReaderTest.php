<?php

use App\Modules\Billing\Actions\VoidInvoice;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Communications\Models\CustomerMessage;
use App\Modules\Communications\Models\MessageTemplate;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Payments\Data\Settings\CardReaderSettings;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Jobs\SettleReaderPayment;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Actions\UpdateSettings;
use App\Modules\Platform\Enums\DefaultRole;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;
use Tests\Feature\Modules\Integrations\Fixtures\FakeStripeReaders;

/*
| Card payments in person on a reader of Stripe (DES-0040, #47). The answers
| of Stripe are made up from its documentation; nothing is sent to Stripe.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Mail::fake();
    Queue::fake([SettleReaderPayment::class]);
    MessageTemplate::factory()->create(['key' => 'payment_receipt']);
    IntegrationConnection::factory()->forProvider('stripe')->withCredentials(['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_testing'])->create();
    app(UpdateSettings::class)->handle(null, CardReaderSettings::class, ['readers' => [['id' => 'tmr_1', 'name' => 'Front desk']]]);
    $this->stripe = FakeStripeReaders::start();
    $this->user = MoneyFixtures::user(DefaultRole::Accounts);
    $this->invoice = MoneyFixtures::issuedInvoice();
    $this->actingAs($this->user);
    $this->start = fn (string $amount = '100', string $reader = 'tmr_1', ?Invoice $invoice = null) => $this->post(route('payments.reader.store', $invoice ?? $this->invoice), ['amount' => $amount, 'reader' => $reader]);
    $this->check = fn (): array => $this->postJson(route('payments.reader.check', PaymentCheckout::query()->latest('id')->first()))->assertOk()->json();
    $this->cancel = fn () => $this->post(route('payments.reader.cancel', PaymentCheckout::query()->latest('id')->first()));
    $this->panel = fn (): array => collect($this->get(route('invoices.show', $this->invoice))->assertOk()->inertiaProps('panels'))->firstWhere('key', 'payments.invoice_payments')['props'];
    $this->settle = fn () => app()->call([new SettleReaderPayment(PaymentCheckout::query()->latest('id')->first()->id), 'handle']);
});

it('takes a part of an invoice on the reader and records it once', function () {
    ($this->start)('40')->assertRedirect(route('invoices.show', $this->invoice))->assertSessionHasNoErrors();

    expect($this->stripe->calls[0])->toBe(['POST payment_intents', [
        'amount' => '4000',
        'currency' => 'aud',
        'allowed_payment_method_types' => ['card_present'],
        'capture_method' => 'automatic',
        'description' => "Invoice {$this->invoice->number}",
        'metadata' => ['checkout_id' => (string) PaymentCheckout::query()->sole()->id, 'invoice_id' => (string) $this->invoice->id],
    ]])->and($this->stripe->calls[1])->toBe(['POST terminal/readers/tmr_1/process_payment_intent', [
        'payment_intent' => 'pi_1',
        'process_config' => ['enable_customer_cancellation' => 'true', 'skip_tipping' => 'true'],
    ]])
        ->and(($this->panel)()['readerPayment'])->toMatchArray(['amount' => '40.0000', 'reader' => 'Front desk'])
        ->and(($this->check)())->toBe(['isWaiting' => true, 'isPaid' => false, 'failure' => null])
        ->and(Payment::query()->count())->toBe(0);

    $this->stripe->tapCard();
    expect(($this->check)())->toBe(['isWaiting' => false, 'isPaid' => true, 'failure' => null]);
    // The webhook comes second.
    stripeReaderReports($this->stripe->payments['pi_1']);

    expect(Payment::query()->sole())
        ->method->toBe(PaymentMethod::CardTerminal)
        ->external_id->toBe('pi_1')
        ->recorded_by->toBe($this->user->id)
        ->amount->storageValue()->toBe('40.0000')
        ->and($this->invoice->refresh())->status->toBe(InvoiceStatus::PartiallyPaid)->balance_due->storageValue()->toBe('60.0000')
        ->and(CustomerMessage::query()->count())->toBe(1)
        ->and(($this->panel)())->readerPayment->toBeNull()->cardReaders->maximum->toBe('60.0000');
});

/**
 * @param  array<string, mixed>  $payment
 */
function stripeReaderReports(array $payment): void
{
    $payload = json_encode(['id' => 'evt_'.$payment['id'], 'type' => 'payment_intent.succeeded', 'created' => now()->timestamp, 'data' => ['object' => $payment]]);
    $signedAt = now()->timestamp;

    test()->call('POST', route('integrations.webhooks.store', 'stripe'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$signedAt},v1=".hash_hmac('sha256', "{$signedAt}.{$payload}", 'whsec_testing'),
    ], content: $payload)->assertSuccessful();
}

it('records a payment from the webhook alone', function () {
    ($this->start)();
    $this->stripe->tapCard();
    stripeReaderReports($this->stripe->payments['pi_1']);

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Completed);
});

it('says why a card was not charged and stops that payment, so the next try cannot charge twice', function (string $code, ?string $declineCode, string $words) {
    ($this->start)();
    $this->stripe->fail($code, $declineCode);

    expect(($this->check)())->isWaiting->toBeFalse()->isPaid->toBeFalse()->failure->toContain($words)
        ->and($this->stripe->payments['pi_1']['status'])->toBe('canceled')
        ->and($this->invoice->refresh()->amount_paid->isZero())->toBeTrue();

    ($this->start)()->assertSessionHasNoErrors();
    $this->stripe->tapCard();
    ($this->check)();
    expect(Payment::query()->sole()->external_id)->toBe('pi_2');
})->with([
    'declined' => ['card_declined', 'generic_decline', 'declined the card'],
    'no money' => ['card_declined', 'insufficient_funds', 'not enough money'],
    'older reader without details' => ['card_declined', null, 'declined the card'],
    'expired' => ['expired_card', 'expired_card', 'expired'],
    'customer cancelled' => ['customer_canceled', null, 'customer cancelled'],
]);

it('records the payment when the reader lost its connection after the bank said yes', function () {
    ($this->start)();
    $this->stripe->tapCard();
    $this->stripe->fail('connection_error');

    expect(($this->check)()['isPaid'])->toBeTrue()->and(Payment::query()->count())->toBe(1);
});

it('charges nothing when the reader does not take the payment', function (int $status, string $code, string $words) {
    $this->stripe->errors['/process_payment_intent'] = [$status, $code];

    ($this->start)()->assertSessionHasErrors('reader');

    expect(session('errors')->first('reader'))->toContain($words)
        ->and($this->stripe->payments['pi_1']['status'])->toBe('canceled')
        ->and(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Failed)
        ->and(($this->panel)()['readerPayment'])->toBeNull();
})->with([
    'offline' => [400, 'terminal_reader_offline', 'offline'],
    'busy' => [400, 'terminal_reader_busy', 'busy'],
    'no answer' => [400, 'terminal_reader_timeout', 'gave no answer'],
]);

it('keeps the payment open when nobody knows whether the reader shows it', function () {
    $this->stripe->errors = ['/process_payment_intent' => [400, 'terminal_reader_timeout'], '/cancel' => [500, 'api_error']];

    ($this->start)()->assertSessionHasNoErrors();
    expect(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Open);
    ($this->start)()->assertSessionHasErrors('payment');
    ($this->cancel)()->assertSessionHasErrors('payment');

    $this->stripe->errors = [];
    ($this->cancel)()->assertSessionHasNoErrors();
    expect(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Expired);
});

it('cancels a payment on the reader', function () {
    ($this->start)();
    ($this->cancel)()->assertRedirect(route('invoices.show', $this->invoice))->assertSessionHasNoErrors();

    expect($this->stripe->payments['pi_1']['status'])->toBe('canceled')
        ->and($this->stripe->action)->toBeNull()
        ->and(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Expired);
});

it('records the payment when the customer was faster than the cancel button', function () {
    ($this->start)();
    $this->stripe->tapCard();
    ($this->cancel)()->assertSessionHasNoErrors();

    expect($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)->and(Payment::query()->count())->toBe(1);
});

it('waits with cancelling while the bank checks the card', function () {
    ($this->start)();
    $this->stripe->errors['/cancel_action'] = [400, 'terminal_reader_busy'];

    ($this->cancel)()->assertSessionHasErrors('payment');

    expect($this->stripe->payments['pi_1']['status'])->toBe('requires_payment_method')
        ->and(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Open);
});

it('leaves the payment of somebody else on the reader alone', function () {
    ($this->start)();
    $this->stripe->action['process_payment_intent']['payment_intent'] = 'pi_of_the_shop';

    expect(($this->check)()['failure'])->toContain('something else')
        ->and($this->stripe->paths())->not->toContain('POST terminal/readers/tmr_1/cancel_action');
});

it('refuses what cannot be taken', function (Closure $prepare, string $amount, string $reader, string $field) {
    $prepare($this);

    ($this->start)($amount, $reader)->assertSessionHasErrors($field);

    expect($this->stripe->calls)->toBe([])->and(PaymentCheckout::query()->count())->toBe(0);
})->with([
    'more than is due' => [fn () => null, '100.01', 'tmr_1', 'amount'],
    'less than Stripe takes' => [fn () => null, '0.49', 'tmr_1', 'amount'],
    'a reader that is not in the settings' => [fn () => null, '100', 'tmr_2', 'reader'],
    'a paid invoice' => [fn ($test) => $test->invoice->update(['status' => InvoiceStatus::Paid, 'balance_due' => '0.0000']), '100', 'tmr_1', 'payment'],
    'without a connection' => [fn () => IntegrationConnection::query()->delete(), '100', 'tmr_1', 'payment'],
]);

it('gives a reader one invoice at a time', function () {
    ($this->start)();
    $other = MoneyFixtures::issuedInvoice();
    ($this->start)(invoice: $other)->assertSessionHasErrors('reader');

    // Nobody finished the first one.
    $this->travel(11)->minutes();
    ($this->settle)();
    ($this->start)(invoice: $other)->assertSessionHasNoErrors();
});

it('settles what nobody waited for', function (Closure $happens, CheckoutStatus $status, int $payments) {
    ($this->start)();
    Queue::assertPushed(SettleReaderPayment::class, fn (SettleReaderPayment $job): bool => $job->delay->equalTo(PaymentCheckout::query()->sole()->expires_at));
    $happens($this->stripe);
    $this->travel(11)->minutes();

    ($this->settle)();

    expect(PaymentCheckout::query()->sole()->status)->toBe($status)->and(Payment::query()->count())->toBe($payments);
})->with([
    'no card came' => [fn () => null, CheckoutStatus::Expired, 0],
    'the card was charged' => [fn (FakeStripeReaders $stripe) => $stripe->tapCard(), CheckoutStatus::Completed, 1],
    'the card was declined' => [fn (FakeStripeReaders $stripe) => $stripe->fail('card_declined'), CheckoutStatus::Failed, 0],
]);

it('frees the reader when the invoice is voided', function () {
    ($this->start)();
    app(VoidInvoice::class)->handle(null, $this->invoice, 'Mistake');

    expect(PaymentCheckout::query()->sole()->status)->toBe(CheckoutStatus::Expired)->and($this->stripe->action)->toBeNull();
});

it('refunds to the card and does not let the payment be undone', function () {
    ($this->start)();
    $this->stripe->tapCard();
    ($this->check)();
    $payment = Payment::query()->sole();
    MoneyFixtures::credit($this->invoice->refresh(), '30');

    $this->post(route('payments.reverse', $payment), ['reason' => 'Mistake'])->assertSessionHasErrors('payment');
    expect(($this->panel)()['payments'][0])
        ->canReverse->toBeFalse()
        ->refund->methods->{0}->toBe(['value' => 'online', 'label' => 'Back to the card, with Stripe']);

    $this->post(route('payments.refund', $payment), ['amount' => '30', 'method' => 'online'])->assertSessionHasNoErrors();
    expect(collect($this->stripe->calls)->last())->toMatchArray(['POST refunds', ['payment_intent' => 'pi_1', 'amount' => '3000', 'metadata' => ['refund_id' => (string) PaymentRefund::query()->sole()->id]]]);
});

it('is only for people who may record payments', function () {
    ($this->start)();
    $checkout = PaymentCheckout::query()->sole();
    $online = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id]);
    $this->post(route('payments.reader.cancel', $online))->assertNotFound();

    $this->actingAs(MoneyFixtures::user(DefaultRole::Agent));
    ($this->start)()->assertForbidden();
    $this->postJson(route('payments.reader.check', $checkout))->assertForbidden();
    $this->post(route('payments.reader.cancel', $checkout))->assertForbidden();
});

it('is off until a reader is chosen and Stripe is connected', function (Closure $switchOff) {
    expect(($this->panel)()['cardReaders']['readers'])->toBe([['id' => 'tmr_1', 'name' => 'Front desk']]);
    $switchOff();

    expect(($this->panel)()['cardReaders'])->toBeNull();
})->with([
    'no reader' => [fn () => app(UpdateSettings::class)->handle(null, CardReaderSettings::class, ['readers' => []])],
    'no connection' => [fn () => IntegrationConnection::query()->delete()],
]);

it('lists the readers that work without a phone in the settings', function () {
    $page = fn () => $this->get('admin/payments/settings/card-readers')->assertOk();

    $page()->assertInertia(fn ($assert) => $assert
        ->where('provider', 'Stripe')
        ->loadDeferredProps(fn ($reload) => $reload->where('found', ['readers' => [['id' => 'tmr_1', 'name' => 'S700', 'isOnline' => true]], 'error' => null])));

    $this->stripe->errors['terminal/readers'] = [403, 'more_permissions_required'];
    $page()->assertInertia(fn ($assert) => $assert->loadDeferredProps(fn ($reload) => $reload->where('found.readers', [])->where('found.error', fn (string $error): bool => str_contains($error, 'Terminal'))));
});
