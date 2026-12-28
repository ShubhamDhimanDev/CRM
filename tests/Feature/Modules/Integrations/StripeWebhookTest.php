<?php

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Integrations\Actions\ReplayWebhookCall;
use App\Modules\Integrations\Adapters\Stripe\StripeAmounts;
use App\Modules\Integrations\Enums\WebhookStatus;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Stripe's webhooks as Stripe sends them, signed with the secret of the
| connection (TASK-0107, TASK-0115). Nothing is sent to Stripe.
*/

beforeEach(function () {
    MoneyFixtures::business();
    Mail::fake();
    IntegrationConnection::factory()->forProvider('stripe')->withCredentials(['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_testing'])->create();
    $this->invoice = MoneyFixtures::issuedInvoice();
    $this->checkout = PaymentCheckout::factory()->create(['invoice_id' => $this->invoice->id, 'gateway' => 'stripe', 'external_id' => 'cs_1']);
});

/**
 * @param  array<string, mixed>  $object
 */
function stripeSends(string $eventId, string $type, array $object, string $secret = 'whsec_testing', ?int $signedAt = null): TestResponse
{
    $payload = json_encode(['id' => $eventId, 'type' => $type, 'created' => now()->timestamp, 'data' => ['object' => $object]]);
    $signedAt ??= now()->timestamp;

    return test()->call('POST', route('integrations.webhooks.store', 'stripe'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$signedAt},v1=".hash_hmac('sha256', "{$signedAt}.{$payload}", $secret),
    ], content: $payload);
}

/**
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function stripeSession(array $values = []): array
{
    return ['id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'amount_total' => 10000, 'currency' => 'aud', ...$values];
}

it('records a paid checkout once when Stripe delivers it twice', function () {
    stripeSends('evt_1', 'checkout.session.completed', stripeSession())->assertSuccessful();
    stripeSends('evt_1', 'checkout.session.completed', stripeSession())->assertSuccessful();
    // The same payment under another event.
    stripeSends('evt_2', 'checkout.session.async_payment_succeeded', stripeSession())->assertSuccessful();

    expect(Payment::query()->sole())->external_id->toBe('pi_1')->amount->storageValue()->toBe('100.0000')
        ->and($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid)
        ->and(WebhookCall::query()->pluck('status', 'event_id')->all())->toBe(['evt_1' => WebhookStatus::Processed, 'evt_2' => WebhookStatus::Processed]);
});

it('waits for a payment that takes days', function (string $type, CheckoutStatus $status, int $payments) {
    stripeSends('evt_1', 'checkout.session.completed', stripeSession(['payment_status' => 'unpaid']));
    expect($this->checkout->refresh()->status)->toBe(CheckoutStatus::Processing)->and(Payment::query()->count())->toBe(0);

    stripeSends('evt_2', $type, stripeSession());

    expect($this->checkout->refresh()->status)->toBe($status)->and(Payment::query()->count())->toBe($payments);
})->with([
    'and succeeds' => ['checkout.session.async_payment_succeeded', CheckoutStatus::Completed, 1],
    'and fails' => ['checkout.session.async_payment_failed', CheckoutStatus::Failed, 0],
]);

it('refuses a call that Stripe did not sign', function (string $secret, int $age) {
    stripeSends('evt_1', 'checkout.session.completed', stripeSession(), $secret, now()->timestamp - $age)->assertClientError();

    expect(WebhookCall::query()->count())->toBe(0)->and(Payment::query()->count())->toBe(0);
})->with(['another secret' => ['whsec_guessed', 0], 'an old signature sent again' => ['whsec_testing', 301]]);

it('sets aside what is not about an invoice of the CRM', function () {
    stripeSends('evt_1', 'checkout.session.completed', stripeSession(['id' => 'cs_of_the_shop', 'payment_intent' => 'pi_9']))->assertSuccessful();

    expect(WebhookCall::query()->sole()->status)->toBe(WebhookStatus::Ignored)->and(Payment::query()->count())->toBe(0);
});

it('stores a refund, and one that came before its payment after a replay', function () {
    $refund = ['id' => 're_1', 'payment_intent' => 'pi_1', 'amount' => 2500, 'currency' => 'aud', 'status' => 'succeeded'];
    stripeSends('evt_1', 'refund.created', $refund);
    $early = WebhookCall::query()->sole();
    expect($early->status)->toBe(WebhookStatus::Ignored);

    stripeSends('evt_2', 'checkout.session.completed', stripeSession());
    app(ReplayWebhookCall::class)->handle($early);
    stripeSends('evt_3', 'refund.updated', $refund);

    expect(PaymentRefund::query()->sole())->external_id->toBe('re_1')->amount->storageValue()->toBe('25.0000')->failed_at->toBeNull()
        ->and($this->invoice->refresh()->status)->toBe(InvoiceStatus::Paid);

    stripeSends('evt_4', 'refund.failed', [...$refund, 'status' => 'failed']);
    expect(PaymentRefund::query()->sole()->failed_at)->not->toBeNull();
});

it('converts amounts to the units Stripe counts in', function (string $currency, string $amount, int $units) {
    $currency = Currency::of($currency);

    expect(StripeAmounts::toStripe(Money::of($amount), $currency))->toBe($units)
        ->and(StripeAmounts::fromStripe($units, $currency)->equals(Money::of($amount)))->toBeTrue();
})->with([
    'two decimals' => ['AUD', '12.34', 1234],
    'no decimals' => ['JPY', '1234', 1234],
    'three decimals, in tens' => ['KWD', '1.230', 1230],
    'whole crowns in hundredths' => ['ISK', '1234', 123400],
    'whole shillings in hundredths' => ['UGX', '5000', 500000],
    'ariary without decimals' => ['MGA', '5000', 5000],
]);

it('refuses an amount Stripe cannot take', function (string $currency, string $amount) {
    expect(fn () => StripeAmounts::toStripe(Money::of($amount), Currency::of($currency)))->toThrow(InvalidArgumentException::class);
})->with(['third decimal' => ['KWD', '1.235'], 'part of a crown' => ['ISK', '10.5']]);
