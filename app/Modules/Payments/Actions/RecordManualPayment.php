<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Payments\Data\PaymentEntry;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Platform\Contracts\Concerns\MoneyRules;
use App\Modules\Platform\Contracts\MoneyFormatter;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records money that came by bank transfer, cash or another way outside the
 * CRM (DES-0011 `RecordManualPayment`, #46), at most what is still due. The
 * caller authorises `create` for the invoice.
 */
class RecordManualPayment
{
    use MoneyRules;

    public function __construct(
        private readonly ApplyPayment $applyPayment,
        private readonly Settings $settings,
        private readonly MoneyFormatter $moneyFormatter,
    ) {}

    /**
     * @throws ValidationException keyed `invoice` or by the field of the entry
     */
    public function handle(?User $actor, Invoice $invoice, PaymentEntry $entry): Payment
    {
        $timezone = $this->settings->get(RegionalSettings::class)->timezone;
        $reference = trim((string) $entry->reference);
        $note = trim((string) $entry->note);

        Validator::make([
            'amount' => $entry->amount,
            'method' => $entry->method,
            'date' => $entry->date,
            'reference' => $reference,
            'note' => $note,
        ], [
            'amount' => ['required', ...$this->amountRules(Currency::of($invoice->currency))],
            'method' => ['required', Rule::in(array_column(PaymentMethod::manual(), 'value'))],
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.CarbonImmutable::now($timezone)->toDateString()],
            'reference' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'date.before_or_equal' => __('The date cannot be in the future.'),
        ])->validate();

        $amount = is_numeric($entry->amount)
            ? Money::of($entry->amount)
            : throw ValidationException::withMessages(['amount' => __('Enter an amount above zero.')]);

        return DB::transaction(function () use ($actor, $invoice, $entry, $amount, $reference, $note, $timezone): Payment {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureIsDue($invoice, $amount);

            $payment = Payment::query()->create([
                'invoice_id' => $invoice->id,
                'method' => PaymentMethod::from($entry->method),
                'amount' => $amount,
                'currency' => $invoice->currency,
                'status' => PaymentStatus::Succeeded,
                // Noon of the day it came, in the time of the business.
                'paid_at' => CarbonImmutable::parse($entry->date, $timezone)->setTime(12, 0)->utc(),
                'reference' => $reference === '' ? null : $reference,
                'note' => $note === '' ? null : $note,
                'recorded_by' => $actor?->id,
            ]);

            $this->applyPayment->handle($payment, $invoice, $actor, $entry->sendReceipt);

            return $payment;
        }, attempts: 3);
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsDue(Invoice $invoice, Money $amount): void
    {
        if (! in_array($invoice->status, InvoiceStates::UNPAID, true)) {
            throw ValidationException::withMessages(['invoice' => match ($invoice->status) {
                InvoiceStatus::Draft => __('Issue the invoice before you record a payment.'),
                InvoiceStatus::Paid => __('This invoice is already paid in full.'),
                InvoiceStatus::Credited => __('This invoice is credited in full, so nothing is due.'),
                default => __('A cancelled invoice cannot get a payment.'),
            }]);
        }

        if ($amount->isZero()) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above zero.')]);
        }

        if ($amount->compare($invoice->balance_due) > 0) {
            throw ValidationException::withMessages(['amount' => __('Only :balance is still due on this invoice.', ['balance' => $this->moneyFormatter->format($invoice->balance_due)])]);
        }
    }
}
