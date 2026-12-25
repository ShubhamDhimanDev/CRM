<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Contracts\CheckoutNotStarted;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\CheckoutRequest;
use App\Modules\Payments\Data\CheckoutSession;
use App\Modules\Payments\Data\OnlinePaymentOption;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\OnlinePaymentOptions;
use App\Modules\Payments\Queries\PaymentGateways;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Sends a customer to a gateway's own page to pay an invoice or a part of it
 * (DES-0011 "Payments: flows", #46). It records no payment; only the
 * gateway's webhook does (`HandleGatewayEvent`).
 *
 * The checkout is saved before the gateway is asked and no lock is held
 * meanwhile, because the answer can take seconds. So the invoice can be
 * voided or paid in between; then the new page is stopped again.
 */
class StartCheckout
{
    use MoneyRules;

    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly OnlinePaymentOptions $options,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @param  string  $amount  A plain decimal such as `1250.50`
     * @param  string  $returnUrl  The customer's page of the invoice; it gets `checkout` in the query after paying
     * @return string The address of the payment page
     *
     * @throws ValidationException keyed `payment` or `amount`
     */
    public function handle(Invoice $invoice, string $gatewayKey, string $amount, string $returnUrl): string
    {
        $currency = Currency::of($invoice->currency);
        Validator::make(['amount' => $amount], ['amount' => ['required', ...$this->amountRules($currency)]])->validate();
        $money = is_numeric($amount) ? Money::of($amount) : Money::zero();

        $gateway = $this->gateways->find($gatewayKey) ?? $this->refuse(__('This way to pay is not available now.'));

        $checkout = DB::transaction(function () use ($invoice, $gateway, $money): PaymentCheckout {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureCanBePaid($invoice, $gateway, $money);

            return PaymentCheckout::query()->create([
                'invoice_id' => $invoice->id,
                'gateway' => $gateway->key(),
                'amount' => $money,
                'currency' => $invoice->currency,
                'status' => CheckoutStatus::Pending,
            ]);
        }, attempts: 3);

        $session = $this->start($gateway, $checkout, $invoice, $money, $currency, $returnUrl);

        if (! $this->open($checkout, $session, $gateway, $money)) {
            $this->stop($gateway, $checkout, $session);
            $this->refuse(__('This invoice changed in the meantime. Open it again to see what is due.'));
        }

        return $session->redirectUrl;
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBePaid(Invoice $invoice, PaymentGateway $gateway, Money $amount): void
    {
        $option = $this->option($invoice, $gateway) ?? $this->refuse(__('This invoice cannot be paid online now.'));

        $refusal = match (true) {
            $amount->compare($option->maximum) > 0 => __('You can pay at most :amount.', ['amount' => $this->moneyFormatter->format($option->maximum)]),
            ! $option->allowsPart() && ! $amount->equals($option->maximum) => __('This invoice can only be paid in full: :amount.', ['amount' => $this->moneyFormatter->format($option->maximum)]),
            $amount->compare($option->minimum) < 0 => __('You can pay at least :amount.', ['amount' => $this->moneyFormatter->format($option->minimum)]),
            ! $option->isMultipleOfStep($amount) => __('The amount must be a multiple of :step.', ['step' => $this->moneyFormatter->format($option->step)]),
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['amount' => $refusal]);
        }
    }

    private function option(Invoice $invoice, PaymentGateway $gateway): ?OnlinePaymentOption
    {
        return array_find($this->options->for($invoice), fn (OnlinePaymentOption $option): bool => $option->gateway === $gateway->key());
    }

    /**
     * @throws ValidationException
     */
    private function start(PaymentGateway $gateway, PaymentCheckout $checkout, Invoice $invoice, Money $amount, Currency $currency, string $returnUrl): CheckoutSession
    {
        try {
            return $gateway->startCheckout(new CheckoutRequest(
                checkoutId: $checkout->id,
                invoiceId: $invoice->id,
                description: __('Invoice :number', ['number' => $invoice->number]),
                amount: $amount,
                currency: $currency,
                customerEmail: $invoice->contact->email,
                successUrl: $returnUrl.(str_contains($returnUrl, '?') ? '&' : '?').'checkout='.$checkout->id,
                cancelUrl: $returnUrl,
                // Two installs can share an account at the gateway, so the id alone is not enough.
                idempotencyKey: "checkout:{$checkout->id}:".Str::uuid()->toString(),
            ));
        } catch (CheckoutNotStarted $exception) {
            $checkout->update(['status' => CheckoutStatus::Failed]);

            throw ValidationException::withMessages($exception->isAmountRefused
                ? ['amount' => __('This amount cannot be paid online. Choose another amount or pay another way.')]
                : ['payment' => __('The payment could not be started. Nothing was charged. Try again later or pay another way.')]);
        }
    }

    /**
     * @return bool False when the invoice no longer takes this payment
     */
    private function open(PaymentCheckout $checkout, CheckoutSession $session, PaymentGateway $gateway, Money $amount): bool
    {
        return DB::transaction(function () use ($checkout, $session, $gateway, $amount): bool {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($checkout->invoice_id);
            $option = $this->option($invoice, $gateway);

            // Open in either case: until the page is stopped, somebody could pay on it.
            $checkout->update(['status' => CheckoutStatus::Open, 'external_id' => $session->externalId, 'expires_at' => $session->expiresAt]);

            return $option !== null && $amount->compare($option->maximum) <= 0;
        }, attempts: 3);
    }

    /**
     * The customer never got the address, so a page that cannot be stopped
     * now does no harm and ends by itself.
     */
    private function stop(PaymentGateway $gateway, PaymentCheckout $checkout, CheckoutSession $session): void
    {
        try {
            if ($gateway->expireCheckout($session->externalId)) {
                $checkout->update(['status' => CheckoutStatus::Expired]);
            }
        } catch (RuntimeException $exception) {
            report($exception);
        }
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
