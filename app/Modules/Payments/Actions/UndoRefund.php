<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Payments\Models\PaymentRefund;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a refund a person noted by mistake (DES-0023), as `ReversePayment`
 * does for a payment. One made at a gateway cannot be taken back. The caller
 * authorises `undo` on the refund.
 */
class UndoRefund
{
    public const int REASON_MAX = 200;

    public function __construct(private readonly FailRefund $failRefund) {}

    /**
     * @throws ValidationException keyed `refund` or `reason`
     */
    public function handle(?User $actor, PaymentRefund $refund, string $reason): PaymentRefund
    {
        $reason = trim($reason);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:'.self::REASON_MAX]])->validate();

        $refusal = match (true) {
            $refund->gateway !== null => __('A refund that was made online cannot be undone.'),
            $refund->failed_at !== null => __('This refund is already undone.'),
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['refund' => $refusal]);
        }

        return $this->failRefund->handle($refund, $reason, $actor);
    }
}
