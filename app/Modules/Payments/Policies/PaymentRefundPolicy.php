<?php

namespace App\Modules\Payments\Policies;

use App\Models\User;
use App\Modules\Payments\Models\PaymentRefund;

/**
 * Record checks for refunds. A refund is seen with its invoice.
 */
class PaymentRefundPolicy
{
    public function view(User $user, PaymentRefund $refund): bool
    {
        return $user->can('view', $refund->payment->invoice);
    }

    public function acknowledge(User $user, PaymentRefund $refund): bool
    {
        return $user->can(PaymentRefund::ACKNOWLEDGE_PERMISSION) && $this->view($user, $refund);
    }

    public function undo(User $user, PaymentRefund $refund): bool
    {
        return $user->can(PaymentRefund::CREATE_PERMISSION) && $this->view($user, $refund);
    }
}
