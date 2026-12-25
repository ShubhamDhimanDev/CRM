<?php

namespace App\Modules\Payments\Queries;

use App\Models\User;
use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Queries\InvoiceStates;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\Settings;
use App\Modules\Platform\Data\Settings\RegionalSettings;
use Carbon\CarbonImmutable;

/**
 * The payments and refunds of an invoice, for the panel on its page. Whoever
 * sees the invoice sees them.
 */
class PaymentsOfInvoice
{
    public function __construct(private readonly Settings $settings) {}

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
        $mayAcknowledge = $user->can(PaymentRefund::ACKNOWLEDGE_PERMISSION);
        $payments = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->with(['recorder:id,name', 'reverser:id,name', 'refunds.acknowledger:id,name'])
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->get();

        return [
            'invoiceId' => $invoice->id,
            'currency' => $invoice->currency,
            'balanceDue' => $invoice->balance_due->storageValue(),
            'canRecord' => in_array($invoice->status, InvoiceStates::UNPAID, true) && $user->can('create', [Payment::class, $invoice]),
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
                'canReverse' => $mayReverse && $payment->status === PaymentStatus::Succeeded && $payment->method !== PaymentMethod::Online,
                'refunds' => array_values($payment->refunds->map(fn (PaymentRefund $refund): array => [
                    'id' => $refund->id,
                    'amount' => $refund->amount->storageValue(),
                    'detectedAt' => $refund->detected_at->toIso8601String(),
                    'failedAt' => $refund->failed_at?->toIso8601String(),
                    'acknowledgedAt' => $refund->acknowledged_at?->toIso8601String(),
                    'acknowledgedBy' => $refund->acknowledger?->name,
                    'canAcknowledge' => $mayAcknowledge && $refund->acknowledged_at === null,
                ])->all()),
            ])->all()),
        ];
    }
}
