<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Payments\Database\Factories\PaymentRefundFactory;
use App\Modules\Payments\Enums\PaymentMethod;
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
 * Money given back to a customer (DES-0011 V7, V13, DES-0023). Morph alias
 * `payments.refund`. It is one of these:
 * - made at the gateway's own dashboard: `external_id`, but no
 *   `requested_by`; somebody from accounts confirms having seen it;
 * - asked for in the CRM and made at the gateway: `idempotency_key`, and
 *   `external_id` once the gateway answered;
 * - noted by hand: `method` and no gateway.
 *
 * With `failed_at` the money did not reach the customer and it does not
 * count.
 *
 * @property int $id
 * @property int $payment_id
 * @property PaymentMethod|null $method
 * @property string|null $gateway
 * @property string|null $external_id
 * @property string|null $reference
 * @property string|null $idempotency_key
 * @property Money $amount
 * @property string $currency
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $failure_reason
 * @property int|null $requested_by
 * @property int|null $acknowledged_by
 * @property CarbonImmutable|null $acknowledged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Payment $payment
 * @property-read User|null $acknowledger
 * @property-read User|null $requester
 */
#[Fillable(['payment_id', 'method', 'gateway', 'external_id', 'reference', 'idempotency_key', 'amount', 'currency', 'detected_at', 'failed_at', 'failure_reason', 'requested_by', 'acknowledged_by', 'acknowledged_at'])]
#[UseFactory(PaymentRefundFactory::class)]
class PaymentRefund extends Model
{
    /** @use HasFactory<PaymentRefundFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'payments.refund';

    public const string ACKNOWLEDGE_PERMISSION = 'payments.refund.acknowledge';

    /**
     * The ability to give money back and to undo a refund noted by mistake.
     */
    public const string CREATE_PERMISSION = 'payments.refund.create';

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
     * Who made it in the CRM; null when it was made at the gateway itself.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Whether the gateway was asked for it but has not answered yet.
     */
    public function isPending(): bool
    {
        return $this->gateway !== null && $this->external_id === null && $this->failed_at === null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payment_id' => 'integer',
            'method' => PaymentMethod::class,
            'amount' => AsMoney::rounded(),
            'detected_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'requested_by' => 'integer',
            'acknowledged_by' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
        ];
    }
}
