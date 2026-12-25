<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Payments\Models\PaymentRefund;
use Illuminate\Support\Facades\DB;

/**
 * Somebody from accounts confirms having seen a refund that was made at the
 * payment provider (DES-0011 V7). The first one counts. The caller authorises
 * `acknowledge` on the refund.
 */
class AcknowledgeRefund
{
    public function handle(User $actor, PaymentRefund $refund): PaymentRefund
    {
        return DB::transaction(function () use ($actor, $refund): PaymentRefund {
            $refund = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($refund->acknowledged_at === null) {
                $refund->update(['acknowledged_by' => $actor->id, 'acknowledged_at' => now()]);
            }

            return $refund;
        });
    }
}
