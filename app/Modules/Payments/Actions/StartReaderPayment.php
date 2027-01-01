<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Contracts\CardReaderGateway;
use App\Modules\Payments\Contracts\ReaderPaymentRefused;
use App\Modules\Payments\Data\CardReader;
use App\Modules\Payments\Data\ReaderPaymentRequest;
use App\Modules\Payments\Data\Settings\CardReaderSettings;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Payments\Jobs\SettleReaderPayment;
use App\Modules\Payments\Models\PaymentCheckout;
use App\Modules\Payments\Queries\CardReaders;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Has a card reader ask the customer for the card, for an invoice or a part
 * of it (DES-0040, #47). It records no payment; only what the provider says
 * about it does (`HandleGatewayEvent`). The caller authorises `create` for
 * the invoice.
 *
 * As with `StartCheckout`, no lock is held while the provider is asked. The
 * checkout stays pending until the reader has answered, so nobody takes a
 * reader that does not show it yet for one that has given up.
 */
class StartReaderPayment
{
    use MoneyRules;

    /**
     * Minutes the reader waits for the card at most.
     */
    public const int WAIT_MINUTES = 10;

    public function __construct(
        private readonly CardReaders $cardReaders,
        private readonly CancelReaderPayment $cancelReaderPayment,
        private readonly Settings $settings,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @param  string  $amount  A plain decimal such as `1250.50`
     *
     * @throws ValidationException keyed `payment`, `reader` or `amount`
     */
    public function handle(User $actor, Invoice $invoice, string $amount, string $readerId): PaymentCheckout
    {
        $currency = Currency::of($invoice->currency);
        Validator::make(['amount' => $amount], ['amount' => ['required', ...$this->amountRules($currency)]])->validate();
        $money = is_numeric($amount) ? Money::of($amount) : Money::zero();

        $gateway = $this->cardReaders->gateway() ?? $this->refuse('payment', __('Card readers are not connected now.'));
        $reader = $this->settings->get(CardReaderSettings::class)->find($readerId) ?? $this->refuse('reader', __('Choose a card reader.'));

        $checkout = DB::transaction(function () use ($actor, $invoice, $gateway, $reader, $money): PaymentCheckout {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureCanBePaid($invoice, $gateway, $money);
            $this->ensureIsFree($invoice, $reader);

            $checkout = PaymentCheckout::query()->create([
                'invoice_id' => $invoice->id,
                'gateway' => $gateway->key(),
                'reader_id' => $reader->id,
                'reader_name' => $reader->name,
                'amount' => $money,
                'currency' => $invoice->currency,
                'status' => CheckoutStatus::Pending,
                'expires_at' => now()->addMinutes(self::WAIT_MINUTES),
                'started_by' => $actor->id,
            ]);

            // Also when this process ends, or nobody looks at the page any more.
            SettleReaderPayment::dispatch($checkout->id)->delay($checkout->expires_at)->afterCommit();

            return $checkout;
        }, attempts: 3);

        $this->prepare($gateway, $checkout, $invoice, $money, $currency);
        $this->present($gateway, $checkout, $reader);
        $this->open($gateway, $checkout, $money);

        return $checkout->refresh();
    }

    /**
     * @throws ValidationException
     */
    private function ensureCanBePaid(Invoice $invoice, CardReaderGateway $gateway, Money $amount): void
    {
        $option = $this->cardReaders->option($invoice, $gateway) ?? $this->refuse('payment', __('Nothing can be taken by card for this invoice now.'));

        $refusal = match (true) {
            $amount->compare($option->maximum) > 0 => __('You can take at most :amount.', ['amount' => $this->moneyFormatter->format($option->maximum)]),
            $amount->compare($option->minimum) < 0 => __('You can take at least :amount.', ['amount' => $this->moneyFormatter->format($option->minimum)]),
            ! $option->isMultipleOfStep($amount) => __('The amount must be a multiple of :step.', ['step' => $this->moneyFormatter->format($option->step)]),
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['amount' => $refusal]);
        }
    }

    /**
     * A reader would drop the payment it shows for a new one without a word.
     *
     * @throws ValidationException
     */
    private function ensureIsFree(Invoice $invoice, CardReader $reader): void
    {
        if ($this->cardReaders->underWay($invoice) !== null) {
            $this->refuse('payment', __('A card payment for this invoice is already under way. Cancel it first.'));
        }

        $isTaken = PaymentCheckout::query()
            ->where('reader_id', $reader->id)
            ->whereIn('status', [CheckoutStatus::Pending, CheckoutStatus::Open])
            ->where(fn (Builder $query): Builder => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();

        if ($isTaken) {
            $this->refuse('reader', __(':reader is taking the payment of another invoice. Wait until it is finished or choose another reader.', ['reader' => $reader->name]));
        }
    }

    /**
     * @throws ValidationException
     */
    private function prepare(CardReaderGateway $gateway, PaymentCheckout $checkout, Invoice $invoice, Money $amount, Currency $currency): void
    {
        try {
            $externalId = $gateway->prepare(new ReaderPaymentRequest(
                checkoutId: $checkout->id,
                invoiceId: $invoice->id,
                description: __('Invoice :number', ['number' => $invoice->number]),
                amount: $amount,
                currency: $currency,
                // Two installs can share an account at the provider, so the id alone is not enough.
                idempotencyKey: "reader:{$checkout->id}:".Str::uuid()->toString(),
            ));
        } catch (RuntimeException $exception) {
            // One that was prepared without our knowing is on no reader, so nobody can pay it.
            $message = $exception instanceof ReaderPaymentRefused ? $exception->getMessage() : __('The payment provider gave no answer. Nothing was charged. Try again in a moment.');
            $checkout->update(['status' => CheckoutStatus::Failed, 'failure_reason' => Str::limit($message, 250)]);

            $this->refuse('payment', $message);
        }

        // Before the reader shows it, so its webhook always finds it.
        $checkout->update(['external_id' => $externalId]);
    }

    /**
     * Without a clear answer the reader may ask for the card all the same,
     * so the payment is stopped before anybody is told that it failed.
     *
     * @throws ValidationException
     */
    private function present(CardReaderGateway $gateway, PaymentCheckout $checkout, CardReader $reader): void
    {
        try {
            $gateway->present((string) $checkout->external_id, $reader->id);

            return;
        } catch (RuntimeException $exception) {
            $message = $exception instanceof ReaderPaymentRefused
                ? $exception->getMessage()
                : __(':reader gave no answer. Nothing was charged. Check that it is on and online, then try again.', ['reader' => $reader->name]);
        }

        try {
            $isStopped = $gateway->cancel((string) $checkout->external_id, $reader->id);
        } catch (RuntimeException $exception) {
            // Still not known. The page shows it as under way, and it can be cancelled there.
            report($exception);

            return;
        }

        if ($isStopped) {
            $checkout->update(['status' => CheckoutStatus::Failed, 'failure_reason' => Str::limit($message, 250)]);
            $this->refuse('reader', $message);
        }
    }

    /**
     * The invoice can have been paid or voided meanwhile; then the reader
     * stops asking.
     *
     * @throws ValidationException
     */
    private function open(CardReaderGateway $gateway, PaymentCheckout $checkout, Money $amount): void
    {
        $isStillDue = DB::transaction(function () use ($gateway, $checkout, $amount): bool {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($checkout->invoice_id);
            // The webhook can have come first.
            PaymentCheckout::query()->whereKey($checkout->id)->where('status', CheckoutStatus::Pending)->update(['status' => CheckoutStatus::Open]);

            if ($checkout->refresh()->status !== CheckoutStatus::Open) {
                return true;
            }

            $option = $this->cardReaders->option($invoice, $gateway);

            return $option !== null && $amount->compare($option->maximum) <= 0;
        }, attempts: 3);

        if (! $isStillDue && $this->cancelReaderPayment->handle($checkout)->status !== CheckoutStatus::Completed) {
            $this->refuse('payment', __('This invoice changed in the meantime. Open it again to see what is due.'));
        }
    }

    /**
     * @throws ValidationException
     */
    private function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
