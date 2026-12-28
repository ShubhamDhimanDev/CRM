<?php

namespace Tests\Feature\Modules\Payments\Fixtures;

use App\Modules\Payments\Contracts\CheckoutNotStarted;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Contracts\RefundsPayments;
use App\Modules\Payments\Data\CheckoutRequest;
use App\Modules\Payments\Data\CheckoutSession;
use App\Modules\Payments\Data\GatewayEvent;
use App\Modules\Payments\Data\RefundRequest;
use App\Modules\Payments\Enums\GatewayEventType;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Closure;
use RuntimeException;

/**
 * A payment provider named `testing` that keeps what it was asked and answers
 * as the test tells it to.
 */
final class FakeGateway implements PaymentGateway, RefundsPayments
{
    /** @var list<CheckoutRequest> */
    public array $requests = [];

    /** @var list<string> */
    public array $expired = [];

    /** @var list<RefundRequest> */
    public array $refundRequests = [];

    /** Runs when a refund is asked for, and can throw. */
    public ?Closure $whileRefunding = null;

    public bool $isAvailable = true;

    public bool $isDown = false;

    /** Runs while the customer waits for the provider's page. */
    public ?Closure $whileStarting = null;

    public ?GatewayEvent $onReturn = null;

    public static function register(): self
    {
        $gateway = new self;
        app()->instance(self::class, $gateway);
        app()->tag([self::class], PaymentGateway::class);

        return $gateway;
    }

    /**
     * What the provider reports about a checkout page.
     */
    public static function event(GatewayEventType $type, PaymentCheckout $checkout, ?string $paymentId = 'payment_1', string $amount = '100.0000', ?string $currency = 'AUD'): GatewayEvent
    {
        return new GatewayEvent(
            gateway: 'testing',
            type: $type,
            occurredAt: CarbonImmutable::now(),
            checkoutExternalId: $checkout->external_id,
            paymentExternalId: $paymentId,
            amount: Money::of($amount),
            currency: $currency,
        );
    }

    public static function refundEvent(string $paymentId, string $refundId = 'refund_1', string $amount = '40.0000', bool $hasFailed = false, string $currency = 'AUD', ?string $reference = null): GatewayEvent
    {
        return new GatewayEvent(
            gateway: 'testing',
            type: $hasFailed ? GatewayEventType::RefundFailed : GatewayEventType::RefundDetected,
            occurredAt: CarbonImmutable::now(),
            paymentExternalId: $paymentId,
            refundExternalId: $refundId,
            amount: Money::of($amount),
            currency: $currency,
            refundReference: $reference,
        );
    }

    public function key(): string
    {
        return 'testing';
    }

    public function label(): string
    {
        return 'Test card';
    }

    public function isAvailable(): bool
    {
        return $this->isAvailable;
    }

    public function supportsPartial(): bool
    {
        return true;
    }

    public function minimumAmount(Currency $currency): Money
    {
        return Money::of('0.50');
    }

    public function amountStep(Currency $currency): Money
    {
        return Money::of('0.01');
    }

    public function startCheckout(CheckoutRequest $request): CheckoutSession
    {
        if ($this->isDown) {
            throw new CheckoutNotStarted('The provider cannot be reached.');
        }

        $this->requests[] = $request;
        ($this->whileStarting ?? fn (): null => null)();

        return new CheckoutSession("checkout_{$request->checkoutId}", 'https://pay.example.test/'.$request->checkoutId, CarbonImmutable::now()->addDay());
    }

    public function refund(RefundRequest $request): string
    {
        $this->refundRequests[] = $request;
        ($this->whileRefunding ?? fn (): null => null)($request);

        return "refund_{$request->reference}";
    }

    public function handleReturn(string $checkoutExternalId): ?GatewayEvent
    {
        return $this->onReturn;
    }

    public function expireCheckout(string $checkoutExternalId): bool
    {
        if ($this->isDown) {
            throw new RuntimeException('The provider cannot be reached.');
        }

        $this->expired[] = $checkoutExternalId;

        return true;
    }
}
