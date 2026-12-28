<?php

use App\Modules\Integrations\Adapters\Stripe\StripePaymentGateway;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Payments\Contracts\RefundRefused;
use App\Modules\Payments\Data\RefundRequest;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Modules\Billing\Fixtures\MoneyFixtures;

/*
| Refunds the CRM asks Stripe for (DES-0023). Stripe's answers are made up
| from its documentation; nothing is sent to Stripe.
*/

beforeEach(function () {
    MoneyFixtures::business();
    $this->connection = IntegrationConnection::factory()->forProvider('stripe')->withCredentials(['secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_testing'])->create();
    $this->refund = fn (string $amount = '27.5000', string $currency = 'AUD'): string => app(StripePaymentGateway::class)
        ->refund(new RefundRequest('pi_1', Money::of($amount), Currency::of($currency), '7', 'key-1', userIsWaiting: true));
});

it('asks for the amount in cents, with the reference and the key', function () {
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded'])]);

    expect(($this->refund)())->toBe('re_1');

    Http::assertSent(function (Request $request): bool {
        parse_str($request->body(), $sent);

        return $request->url() === 'https://api.stripe.com/v1/refunds'
            && $request->method() === 'POST'
            && $request->hasHeader('Idempotency-Key', 'key-1')
            && $sent === ['payment_intent' => 'pi_1', 'amount' => '2750', 'metadata' => ['refund_id' => '7']];
    });
});

it('takes a refund that is on its way as made', function () {
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 're_1', 'object' => 'refund', 'status' => 'pending'])]);

    expect(($this->refund)())->toBe('re_1');
});

it('says what a person can do when Stripe refuses', function (int $status, ?string $code, string $words) {
    Http::fake(['api.stripe.com/*' => Http::response(['error' => ['type' => 'invalid_request_error', 'code' => $code, 'message' => 'Internal text']], $status)]);

    expect($this->refund)->toThrow(RefundRefused::class, $words);
})->with([
    'refunded already' => [400, 'charge_already_refunded', 'already refunded in full'],
    'disputed' => [400, 'charge_disputed', 'disputes'],
    'no right to refund' => [403, null, 'write Refunds'],
    'wrong key' => [401, null, 'refused the key'],
    'anything else' => [400, 'parameter_invalid_integer', 'refused the refund'],
]);

it('does not know the end when Stripe gives no clear answer', function (int $status) {
    Http::fake(['api.stripe.com/*' => Http::response(['error' => ['type' => 'api_error']], $status)]);

    expect($this->refund)->toThrow(fn (RuntimeException $exception) => expect($exception)->not->toBeInstanceOf(RefundRefused::class));
})->with(['in trouble' => 500, 'too many calls' => 429, 'still busy with it' => 409]);

it('refuses when Stripe made a refund that failed at once', function () {
    Http::fake(['api.stripe.com/*' => Http::response(['id' => 're_1', 'object' => 'refund', 'status' => 'failed'])]);

    expect($this->refund)->toThrow(RefundRefused::class);
});

it('makes no refund without a connection', function () {
    $this->connection->delete();
    Http::fake();

    expect($this->refund)->toThrow(RefundRefused::class, 'not connected');
    Http::assertNothingSent();
});
