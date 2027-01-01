<?php

namespace App\Modules\Payments\Queries;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Payments\Contracts\RefundsPayments;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Money;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The payments and refunds of an invoice, for the panel on its page. Whoever
 * sees the invoice sees them.
 */
class PaymentsOfInvoice
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PaymentGateways $gateways,
        private readonly CardReaders $cardReaders,
    ) {}

    /**
     * @return array<string, mixed>|null Null for a draft, which cannot have any
     */
    public function handle(Invoice $invoice, User $user): ?array
    {
        if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Discarded], true)) {
            return null;
        }

        $timezone = $this->settings->get(RegionalSettings::class)->timezone;
        $mayReverse = $user->can(Payment::REVERSE_PERMISSION);
        $mayRefund = $user->can(PaymentRefund::CREATE_PERMISSION);
        $refundDue = $invoice->refundDue();
        $mayAcknowledge = $user->can(PaymentRefund::ACKNOWLEDGE_PERMISSION);
        $canRecord = in_array($invoice->status, InvoiceStates::UNPAID, true) && $user->can('create', [Payment::class, $invoice]);
        $payments = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->with(['recorder:id,name', 'reverser:id,name', 'refunds' => fn (HasMany $refunds): HasMany => $refunds->orderBy('id'), 'refunds.acknowledger:id,name', 'refunds.requester:id,name'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        return [
            'invoiceId' => $invoice->id,
            'currency' => $invoice->currency,
            'balanceDue' => $invoice->balance_due->storageValue(),
            'refundDue' => $refundDue->storageValue(),
            'uncreditedRefunds' => $invoice->uncreditedRefunds()->storageValue(),
            'canRecord' => $canRecord,
            'cardReaders' => $canRecord ? $this->cardReaders->choices($invoice) : null,
            'readerPayment' => $canRecord ? $this->readerPayment($invoice) : null,
            'today' => CarbonImmutable::now($timezone)->toDateString(),
            'methods' => array_map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => __($method->label())], PaymentMethod::manual()),
            'receiptAddress' => $invoice->contact->email,
            'payments' => array_values($payments->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'amount' => $payment->amount->storageValue(),
                'method' => __($payment->method->label()),
                'status' => $payment->status->value,
                'statusLabel' => __($payment->status->label()),
                'paidOn' => $payment->paid_at->setTimezone($timezone)->toDateString(),
                // Finds an online payment at the provider.
                'reference' => $payment->reference ?? $payment->external_id,
                'note' => $payment->note,
                'recordedBy' => $payment->recorder?->name,
                'reversedAt' => $payment->reversed_at?->toIso8601String(),
                'reversedBy' => $payment->reverser?->name,
                'reverseReason' => $payment->reverse_reason,
                'canReverse' => $mayReverse
                    && $payment->status === PaymentStatus::Succeeded
                    && $payment->gateway === null
                    && $payment->refunds->every(fn (PaymentRefund $refund): bool => $refund->failed_at !== null),
                'refund' => $mayRefund ? $this->refund($payment, $refundDue) : null,
                'refunds' => array_values($payment->refunds->map(fn (PaymentRefund $refund): array => [
                    'id' => $refund->id,
                    'amount' => $refund->amount->storageValue(),
                    'method' => $refund->method === null ? null : __($refund->method->label()),
                    'reference' => $refund->reference ?? $refund->external_id,
                    'refundedOn' => $refund->detected_at->setTimezone($timezone)->toDateString(),
                    'requestedBy' => $refund->requester?->name,
                    'isPending' => $refund->isPending(),
                    'failureReason' => $refund->failure_reason,
                    'canUndo' => $mayRefund && $refund->method !== null && $refund->failed_at === null,
                    'failedAt' => $refund->failed_at?->toIso8601String(),
                    'acknowledgedAt' => $refund->acknowledged_at?->toIso8601String(),
                    'acknowledgedBy' => $refund->acknowledger?->name,
                    'canAcknowledge' => $mayAcknowledge && $refund->acknowledged_at === null,
                ])->all()),
            ])->all()),
        ];
    }

    /**
     * @return array{id: int, amount: string, reader: string}|null Null when no reader is asking for a card
     */
    private function readerPayment(Invoice $invoice): ?array
    {
        $checkout = $this->cardReaders->underWay($invoice);

        return $checkout === null ? null : [
            'id' => $checkout->id,
            'amount' => $checkout->amount->storageValue(),
            'reader' => (string) $checkout->reader_name,
        ];
    }

    /**
     * How much of the payment can be given back now and in which ways, the
     * way it was paid first. Null when there is nothing to give back.
     *
     * @return array{maximum: string, methods: list<array{value: string, label: string}>}|null
     */
    private function refund(Payment $payment, Money $due): ?array
    {
        $left = $payment->refunds
            ->filter(fn (PaymentRefund $refund): bool => $refund->failed_at === null)
            ->reduce(fn (Money $left, PaymentRefund $refund): Money => $left->minus($refund->amount), $payment->amount);
        $maximum = $left->compare($due) > 0 ? $due : $left;

        if ($payment->status !== PaymentStatus::Succeeded || $maximum->isZero() || $maximum->isNegative()) {
            return null;
        }

        $gateway = $payment->gateway === null ? null : $this->gateways->find($payment->gateway);
        $methods = array_map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => __($method->label())], PaymentMethod::manual());

        if ($gateway instanceof RefundsPayments && $gateway->isAvailable()) {
            array_unshift($methods, ['value' => PaymentMethod::Online->value, 'label' => $payment->method === PaymentMethod::CardTerminal
                ? __('Back to the card, with :gateway', ['gateway' => $gateway->label()])
                : __('Online with :gateway', ['gateway' => $gateway->label()])]);
        } else {
            usort($methods, fn (array $a, array $b): int => ($b['value'] === $payment->method->value) <=> ($a['value'] === $payment->method->value));
        }

        return ['maximum' => $maximum->storageValue(), 'methods' => $methods];
    }
}
