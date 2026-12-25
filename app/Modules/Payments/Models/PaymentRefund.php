<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Payments\Database\Factories\PaymentRefundFactory;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A refund made at the gateway (DES-0011 V7, V13). Morph alias
 * `payments.refund`. It changes no balance; somebody from accounts confirms
 * having seen it. With `failed_at` the money did not reach the customer.
 *
 * @property int $id
 * @property int $payment_id
 * @property string $gateway
 * @property string $external_id
 * @property Money $amount
 * @property string $currency
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $failed_at
 * @property int|null $acknowledged_by
 * @property CarbonImmutable|null $acknowledged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Payment $payment
 * @property-read User|null $acknowledger
 */
#[Fillable(['payment_id', 'gateway', 'external_id', 'amount', 'currency', 'detected_at', 'failed_at', 'acknowledged_by', 'acknowledged_at'])]
#[UseFactory(PaymentRefundFactory::class)]
class PaymentRefund extends Model
{
    /** @use HasFactory<PaymentRefundFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'payments.refund';

    public const string ACKNOWLEDGE_PERMISSION = 'payments.refund.acknowledge';

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'amount' => AsMoney::rounded(),
            'detected_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'acknowledged_by' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
        ];
    }
}
