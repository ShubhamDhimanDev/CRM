<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Contracts\IntegrationRequestFailed;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Payments\Contracts\CardReaderGateway;
use App\Modules\Payments\Contracts\ReaderPaymentRefused;
use App\Modules\Payments\Data\CardReader;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Data\ReaderPaymentRequest;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;
use Stripe\Collection;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Terminal\Reader;

/**
 * Payments on the card readers of Stripe Terminal (DES-0040, #47), driven
 * from the server: Stripe passes every step on to the reader, so the browser
 * needs no package of Stripe and no card data reaches the CRM. This works
 * with readers that have a screen and their own internet connection
 * (docs.stripe.com/terminal/payments/collect-card-payment, read on
 * 2026-12-31).
 *
 * One PaymentIntent is one payment; its id is that of the checkout too.
 */
class StripeCardReaders implements CardReaderGateway
{
    /**
     * Readers that need an app on a phone next to them.
     */
    private const array NEED_AN_APP = [
        Reader::DEVICE_TYPE_BBPOS_CHIPPER2X,
        Reader::DEVICE_TYPE_BBPOS_WISEPAD3,
        Reader::DEVICE_TYPE_MOBILE_PHONE_READER,
        Reader::DEVICE_TYPE_STRIPE_M2,
    ];

    private const string PAYMENT_ACTION = 'process_payment_intent';

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly StripeApi $api,
    ) {}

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

    public function minimumAmount(Currency $currency): Money
    {
        return StripeAmounts::minimum($currency);
    }

    public function amountStep(Currency $currency): Money
    {
        return StripeAmounts::step($currency);
    }

    public function readers(): array
    {
        try {
            $readers = $this->call(/** @return Collection<Reader> */ fn (StripeClient $stripe): Collection => $stripe->terminal->readers->all(['limit' => 100]));
        } catch (IntegrationRequestFailed $exception) {
            throw $exception->status === 403 ? new RuntimeException($this->missingRight()) : $exception;
        }

        $found = [];

        foreach ($readers->data as $reader) {
            if (! in_array($reader->device_type, self::NEED_AN_APP, true)) {
                $found[] = new CardReader($reader->id, $reader->label, $reader->status === Reader::STATUS_ONLINE);
            }
        }

        return $found;
    }

    public function prepare(ReaderPaymentRequest $request): string
    {
        try {
            return $this->call(fn (StripeClient $stripe): PaymentIntent => $stripe->paymentIntents->create([
                'amount' => StripeAmounts::toStripe($request->amount, $request->currency),
                'currency' => strtolower($request->currency->code),
                'allowed_payment_method_types' => ['card_present'],
                // Taken at once, so there is nothing to collect later.
                'capture_method' => PaymentIntent::CAPTURE_METHOD_AUTOMATIC,
                'description' => $request->description,
                'metadata' => ['checkout_id' => (string) $request->checkoutId, 'invoice_id' => (string) $request->invoiceId],
            ], ['idempotency_key' => $request->idempotencyKey]))->id;
        } catch (IntegrationRequestFailed $exception) {
            throw $exception->isOutage() ? $exception : new ReaderPaymentRefused($this->refusal($exception));
        }
    }

    public function present(string $externalId, string $readerId): void
    {
        try {
            $this->call(fn (StripeClient $stripe): Reader => $stripe->terminal->readers->processPaymentIntent($readerId, [
                'payment_intent' => $externalId,
                // A tip would take more than the invoice asks for.
                'process_config' => ['enable_customer_cancellation' => true, 'skip_tipping' => true],
            ]));
        } catch (IntegrationRequestFailed $exception) {
            // After a timeout the reader can have got the message all the same.
            throw $exception->isOutage() || $exception->errorCode === 'terminal_reader_timeout' ? $exception : new ReaderPaymentRefused($this->refusal($exception));
        }
    }

    public function result(string $externalId, string $readerId): ?GatewayEvent
    {
        $payment = $this->payment($externalId);

        return match ($payment->status) {
            PaymentIntent::STATUS_SUCCEEDED => $this->event($payment, GatewayEventType::PaymentSucceeded),
            PaymentIntent::STATUS_CANCELED => $this->event($payment, GatewayEventType::CheckoutExpired),
            PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD => $this->unpaid($payment, $readerId),
            default => null,
        };
    }

    /**
     * Cancelling the PaymentIntent is what counts; the reader only stops
     * asking for the card, which it also does once the card is refused.
     */
    public function cancel(string $externalId, string $readerId): bool
    {
        $this->clearReader($externalId, $readerId);

        try {
            $this->call(fn (StripeClient $stripe): PaymentIntent => $stripe->paymentIntents->cancel($externalId));

            return true;
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->isOutage() || $exception->isUnauthorized()) {
                throw $exception;
            }

            return match ($this->payment($externalId)->status) {
                PaymentIntent::STATUS_CANCELED => true,
                PaymentIntent::STATUS_SUCCEEDED => false,
                PaymentIntent::STATUS_PROCESSING => throw $this->isBusyWithCard(),
                default => throw $exception,
            };
        }
    }

    /**
     * Another payment on the reader is left alone. A reader that cannot be
     * asked does not matter.
     *
     * @throws ReaderPaymentRefused while the bank is checking the card
     */
    private function clearReader(string $externalId, string $readerId): void
    {
        try {
            $reader = $this->reader($readerId);

            if ($this->paymentOn($reader) === $externalId && $reader->action?->status === 'in_progress') {
                $this->call(fn (StripeClient $stripe): Reader => $stripe->terminal->readers->cancelAction($readerId));
            }
        } catch (IntegrationRequestFailed $exception) {
            if ($exception->errorCode === 'terminal_reader_busy') {
                throw $this->isBusyWithCard();
            }
        }
    }

    /**
     * Nobody has paid yet: the reader still waits, or it has given up.
     */
    private function unpaid(PaymentIntent $payment, string $readerId): ?GatewayEvent
    {
        $reader = $this->reader($readerId);

        if ($this->paymentOn($reader) !== $payment->id) {
            return $this->event($payment, GatewayEventType::PaymentFailed, __('The card reader was used for something else.'));
        }

        if ($reader->action?->status !== 'failed') {
            return null;
        }

        // Older readers do not send it.
        $declineCode = $reader->action->api_error?->toArray()['decline_code'] ?? null;

        return $this->event($payment, GatewayEventType::PaymentFailed, $this->failure($reader->action->failure_code, is_string($declineCode) ? $declineCode : null));
    }

    private function paymentOn(Reader $reader): ?string
    {
        $action = $reader->action?->toArray() ?? [];
        $payment = $action[self::PAYMENT_ACTION]['payment_intent'] ?? null;

        return is_string($payment) ? $payment : null;
    }

    private function event(PaymentIntent $payment, GatewayEventType $type, ?string $failureReason = null): GatewayEvent
    {
        $currency = Currency::of(strtoupper($payment->currency));

        return new GatewayEvent(
            gateway: StripeApi::KEY,
            type: $type,
            occurredAt: CarbonImmutable::now(),
            checkoutExternalId: $payment->id,
            paymentExternalId: $payment->id,
            amount: StripeAmounts::fromStripe($type === GatewayEventType::PaymentSucceeded ? $payment->amount_received : $payment->amount, $currency),
            currency: $currency->code,
            failureReason: $failureReason,
        );
    }

    /**
     * Why the card was not charged. Stripe's own text is not passed on,
     * because it is not in the language of the CRM.
     */
    private function failure(?string $code, ?string $declineCode): string
    {
        return match (true) {
            $code === 'customer_canceled' => __('The customer cancelled on the card reader.'),
            $code === 'connection_error' => __('The card reader lost its connection. Nothing was charged.'),
            $code === 'expired_card' || $declineCode === 'expired_card' => __('The card has expired. Ask for another card.'),
            $declineCode === 'insufficient_funds' => __('There is not enough money on the card. Ask for another card.'),
            $code === 'card_declined' => __('The bank declined the card. Ask for another card.'),
            default => __('The card could not be charged. Try again or ask for another card.'),
        };
    }

    private function refusal(IntegrationRequestFailed $exception): string
    {
        return match (true) {
            $exception->isUnauthorized() => __('Stripe refused the key. Check it on the connections page.'),
            $exception->status === 403 => $this->missingRight(),
            $exception->errorCode === 'terminal_reader_offline' => __('The card reader is offline. Check that it is on and connected to the internet.'),
            $exception->errorCode === 'terminal_reader_busy' => __('The card reader is busy. Wait a moment, take out any card that is still in it, then try again.'),
            $exception->errorCode === 'resource_missing' => __('Stripe does not know this card reader any more. Choose the readers again in the settings.'),
            in_array($exception->errorCode, StripePaymentGateway::AMOUNT_ERRORS, true) => __('Stripe cannot take this amount.'),
            default => __('Stripe refused the card payment. :reason', ['reason' => $exception->getMessage()]),
        };
    }

    private function missingRight(): string
    {
        return __('The Stripe key may not use card readers. Allow it to write PaymentIntents and Terminal in the Stripe dashboard.');
    }

    private function isBusyWithCard(): ReaderPaymentRefused
    {
        return new ReaderPaymentRefused(__('The bank is checking the card now. Wait a few seconds to see the result.'));
    }

    private function payment(string $externalId): PaymentIntent
    {
        return $this->call(fn (StripeClient $stripe): PaymentIntent => $stripe->paymentIntents->retrieve($externalId));
    }

    private function reader(string $readerId): Reader
    {
        return $this->call(fn (StripeClient $stripe): Reader => $stripe->terminal->readers->retrieve($readerId));
    }

    /**
     * Staff and customer wait for every one of these.
     *
     * @template TResult
     *
     * @param  Closure(StripeClient): TResult  $use
     * @return TResult
     *
     * @throws IntegrationRequestFailed
     */
    private function call(Closure $use): mixed
    {
        return $this->api->call($this->connection(), $use, userIsWaiting: true);
    }

    private function connection(): IntegrationConnection
    {
        return $this->connections->for(StripeApi::KEY) ?? throw new RuntimeException(__('Stripe is not connected.'));
    }
}
