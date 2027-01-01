<?php

namespace App\Modules\Integrations\Adapters\Stripe;

use App\Modules\Integrations\Contracts\WebhookHandler;
use App\Modules\Integrations\Contracts\WebhookIgnored;
use App\Modules\Integrations\Data\WebhookEvent;
use App\Modules\Integrations\Models\WebhookCall;
use App\Modules\Integrations\Queries\ActiveConnection;
use App\Modules\Payments\Actions\HandleGatewayEvent;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\WebhookSignature;

/**
 * Stripe's webhooks (#46): what became of a payment page, payments on a card
 * reader (#47) and refunds, made in the CRM or in the client's dashboard. Everything needed is in the event itself.
 *
 * The client may use their account for other things too; events about those
 * are ignored.
 */
class StripeWebhookHandler implements WebhookHandler
{
    /**
     * The events the client's endpoint has to send.
     */
    public const array EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
        // On a card reader. Stripe also sends it for a payment page, which is known by its session.
        'payment_intent.succeeded',
        'refund.created',
        'refund.updated',
        'refund.failed',
    ];

    /**
     * Seconds a signature stays valid.
     */
    private const int TOLERANCE = 300;

    public function __construct(
        private readonly ActiveConnection $connections,
        private readonly HandleGatewayEvent $handleGatewayEvent,
    ) {}

    public function verify(Request $request): bool
    {
        $secret = $this->connections->forWebhook(StripeApi::KEY)?->secrets()->get('webhook_secret');
        $signature = $request->header('Stripe-Signature');

        if ($secret === null || ! is_string($signature)) {
            return false;
        }

        try {
            return WebhookSignature::verifyHeader($request->getContent(), $signature, $secret, self::TOLERANCE);
        } catch (SignatureVerificationException) {
            return false;
        }
    }

    public function events(Request $request): array
    {
        $event = json_decode($request->getContent(), associative: true);
        $id = is_array($event) ? ($event['id'] ?? null) : null;
        $type = is_array($event) ? ($event['type'] ?? null) : null;

        return is_string($id) && in_array($type, self::EVENTS, true)
            ? [new WebhookEvent($id, $type, $this->connections->forWebhook(StripeApi::KEY))]
            : [];
    }

    public function headersToKeep(): array
    {
        return [];
    }

    public function process(WebhookCall $call): void
    {
        $event = $this->gatewayEvent($call);

        if ($event !== null && ! $this->handleGatewayEvent->handle($event)) {
            throw new WebhookIgnored('This is not about a payment of the CRM.');
        }
    }

    /**
     * Null when there is nothing to do.
     */
    private function gatewayEvent(WebhookCall $call): ?GatewayEvent
    {
        $object = $call->json()['data']['object'] ?? null;
        $object = is_array($object) ? $object : [];

        $type = match ($call->event_type) {
            'checkout.session.completed' => match ($object['payment_status'] ?? null) {
                'paid' => GatewayEventType::PaymentSucceeded,
                // A direct debit, for example: the money is there days later or not at all.
                'unpaid' => GatewayEventType::PaymentPending,
                default => null,
            },
            'checkout.session.async_payment_succeeded', 'payment_intent.succeeded' => GatewayEventType::PaymentSucceeded,
            'checkout.session.async_payment_failed' => GatewayEventType::PaymentFailed,
            'checkout.session.expired' => GatewayEventType::CheckoutExpired,
            'refund.created', 'refund.updated', 'refund.failed' => in_array($object['status'] ?? null, ['failed', 'canceled'], true)
                ? GatewayEventType::RefundFailed
                : GatewayEventType::RefundDetected,
            default => null,
        };

        if ($type === null) {
            return null;
        }

        $isRefund = in_array($type, [GatewayEventType::RefundDetected, GatewayEventType::RefundFailed], true);
        $isReader = $call->event_type === 'payment_intent.succeeded';
        $id = $this->text($object, 'id');
        $currency = strtoupper($this->text($object, 'currency') ?? '');

        return new GatewayEvent(
            gateway: StripeApi::KEY,
            type: $type,
            occurredAt: $this->occurredAt($call),
            checkoutExternalId: $isRefund ? null : $id,
            paymentExternalId: $isReader ? $id : $this->text($object, 'payment_intent'),
            refundExternalId: $isRefund ? $id : null,
            amount: $this->amount($object[match (true) {
                $isRefund => 'amount',
                $isReader => 'amount_received',
                default => 'amount_total',
            }] ?? null, $currency),
            currency: $currency === '' ? null : $currency,
            refundReference: $isRefund && is_array($object['metadata'] ?? null) ? $this->text($object['metadata'], StripePaymentGateway::REFUND_REFERENCE) : null,
        );
    }

    /**
     * @param  array<array-key, mixed>  $object
     */
    private function text(array $object, string $key): ?string
    {
        $value = $object[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function amount(mixed $units, string $currency): ?Money
    {
        return is_int($units) && Currency::isKnown($currency) ? StripeAmounts::fromStripe($units, Currency::of($currency)) : null;
    }

    private function occurredAt(WebhookCall $call): CarbonImmutable
    {
        $created = $call->json()['created'] ?? null;

        return is_int($created) ? CarbonImmutable::createFromTimestampUTC($created) : $call->received_at;
    }
}
