<?php

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
use App\Modules\Platform\Contracts\RecordVisibility;

/**
 * Record checks for payments (ADR-0009, DES-0011 "Authorization & tenancy").
 * A payment is seen with its invoice.
 */
class PaymentPolicy
{
    public function __construct(private readonly RecordVisibility $visibility) {}

    public function view(User $user, Payment $payment): bool
    {
        return $user->can('view', $payment->invoice);
    }

    public function create(User $user, Invoice $invoice): bool
    {
        return $this->visibility->allows($user, Payment::RECORD_PERMISSION, $invoice);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->can(PaymentRefund::CREATE_PERMISSION) && $user->can('view', $payment->invoice);
    }

    public function reverse(User $user, Payment $payment): bool
    {
        return $user->can(Payment::REVERSE_PERMISSION) && $user->can('view', $payment->invoice);
    }
}
