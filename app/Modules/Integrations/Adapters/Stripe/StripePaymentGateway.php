<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Data\ProviderField;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Payments\Contracts\CheckoutNotStarted;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\CheckoutRequest;
use App\Modules\Payments\Data\CheckoutSession;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use RuntimeException;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

/**
 * Payments on Stripe's own page, a Checkout Session (DES-0011 "Payments:
 * gateway contract", #46). No card data reaches the CRM. Which ways to pay
 * the page offers, the client sets in their Stripe account.
 */
class StripePaymentGateway implements PaymentGateway
{
    /**
     * Stripe's codes for an amount it does not take.
     */
    private const array AMOUNT_ERRORS = ['amount_too_small', 'amount_too_large'];

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly StripeApi $api,
    ) {}

    /**
     * What an administrator enters. The publishable key is not needed for
     * Stripe's own page.
     *
     * @return list<ProviderField>
     */
    public static function fields(): array
    {
        return [
            new ProviderField('secret_key', 'Secret or restricted key', secret: true, help: 'Starts with sk_ or rk_.'),
            new ProviderField('webhook_secret', 'Signing secret of the webhook', secret: true, help: 'Starts with whsec_. Stripe shows it with the webhook endpoint.'),
        ];
    }

    /**
     * @return list<string>
     */
    public static function setupSteps(): array
    {
        return [
            'Open the Stripe dashboard. Use test mode to try it first; the key and the webhook must come from the same mode.',
            'Create a restricted key that may write Checkout Sessions and nothing else. The secret key works too, but can do much more.',
            'Add a webhook endpoint with the address below, for events of your own account, with the full (snapshot) payload.',
            'Let it send these events: '.implode(', ', StripeWebhookHandler::EVENTS).'.',
            'Copy the key and the signing secret of the endpoint into the fields below.',
        ];
    }

    public function key(): string
    {
        return StripeApi::KEY;
    }

    public function label(): string
    {
        return StripeApi::LABEL;
    }

    public function isAvailable(): bool
    {
        return $this->connections->exists(StripeApi::KEY);
    }

    public function supportsPartial(): bool
    {
        return true;
    }

    public function minimumAmount(Currency $currency): Money
    {
        return StripeAmounts::minimum($currency);
    }

    public function amountStep(Currency $currency): Money
    {
        return StripeAmounts::step($currency);
    }

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        $connection = $this->connections->for(StripeApi::KEY) ?? throw new CheckoutNotStarted('Stripe is not connected.');
        $references = ['checkout_id' => (string) $request->checkoutId, 'invoice_id' => (string) $request->invoiceId];

        try {
            $session = $this->api->call($connection, fn (StripeClient $stripe): Session => $stripe->checkout->sessions->create([
                'mode' => 'payment',
                'submit_type' => 'pay',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($request->currency->code),
                        'unit_amount' => StripeAmounts::toStripe($request->amount, $request->currency),
                        'product_data' => ['name' => $request->description],
                    ],
                ]],
                'client_reference_id' => (string) $request->checkoutId,
                'metadata' => $references,
                // Shown with the payment in the client's dashboard.
                'payment_intent_data' => ['description' => $request->description, 'metadata' => $references],
                ...($request->customerEmail === null ? [] : ['customer_email' => $request->customerEmail]),
                'success_url' => $request->successUrl,
                'cancel_url' => $request->cancelUrl,
            ], ['idempotency_key' => $request->idempotencyKey]), userIsWaiting: true);
        } catch (IntegrationRequestFailed $exception) {
            throw new CheckoutNotStarted($exception->getMessage(), in_array($exception->errorCode, self::AMOUNT_ERRORS, true));
        }

        return new CheckoutSession(
            $session->id,
            $session->url ?? throw new CheckoutNotStarted('Stripe gave no address for the payment page.'),
            CarbonImmutable::createFromTimestampUTC($session->expires_at),
        );
    }

    /**
     * Stripe takes the money on its own page and reports it by webhook.
     */
    public function handleReturn(string $checkoutExternalId): ?GatewayEvent
    {
        return null;
    }

    public function expireCheckout(string $checkoutExternalId): bool
    {
        $connection = $this->connections->for(StripeApi::KEY) ?? throw new RuntimeException('Stripe is not connected, so an open payment page could not be stopped.');

        try {
            $this->api->call($connection, fn (StripeClient $stripe): Session => $stripe->checkout->sessions->expire($checkoutExternalId));

            return true;
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->isOutage() || $exception->isUnauthorized()) {
                throw $exception;
            }

            return $this->hasExpired($connection, $checkoutExternalId, $exception);
        }
    }

    /**
     * Stripe refuses to stop a page that has ended already; how it ended
     * makes the difference.
     *
     * @throws IntegrationRequestFailed when the page is still open, so the refusal had another reason
     */
    private function hasExpired(IntegrationConnection $connection, string $id, IntegrationRequestFailed $refusal): bool
    {
        $session = $this->api->call($connection, fn (StripeClient $stripe): Session => $stripe->checkout->sessions->retrieve($id));

        return match ($session->status) {
            Session::STATUS_EXPIRED => true,
            Session::STATUS_COMPLETE => false,
            default => throw $refusal,
        };
    }
}
