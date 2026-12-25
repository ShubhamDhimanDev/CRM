<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Database\Factories\PaymentFactory;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payment on an invoice (DES-0011 "Payments", #46, #48). Morph alias
 * `payments.payment`.
 *
 * Online payments have a gateway and its id; manual ones have the person who
 * entered them. Visible with their invoice. Never deleted: a manual payment
 * entered by mistake is reversed (V7).
 *
 * @property int $id
 * @property int $invoice_id
 * @property int|null $checkout_id
 * @property PaymentMethod $method
 * @property string|null $gateway
 * @property string|null $external_id
 * @property Money $amount
 * @property string $currency
 * @property PaymentStatus $status
 * @property CarbonImmutable $paid_at
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $recorded_by
 * @property CarbonImmutable|null $reversed_at
 * @property int|null $reversed_by
 * @property string|null $reverse_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Invoice $invoice
 * @property-read PaymentCheckout|null $checkout
 * @property-read User|null $recorder
 * @property-read User|null $reverser
 * @property-read Collection<int, PaymentRefund> $refunds
 */
#[Fillable(['invoice_id', 'checkout_id', 'method', 'gateway', 'external_id', 'amount', 'currency', 'status', 'paid_at', 'reference', 'note', 'recorded_by', 'reversed_at', 'reversed_by', 'reverse_reason'])]
#[UseFactory(PaymentFactory::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'payments.payment';

    /**
     * The scoped ability to enter payments, at the scope of the invoice.
     */
    public const string RECORD_PERMISSION = 'payments.payment.record';

    public const string REVERSE_PERMISSION = 'payments.payment.reverse';

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<PaymentCheckout, $this>
     */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(PaymentCheckout::class, 'checkout_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /**
     * @return HasMany<PaymentRefund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(PaymentRefund::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'checkout_id' => 'integer',
            'method' => PaymentMethod::class,
            'amount' => AsMoney::rounded(),
            'status' => PaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'recorded_by' => 'integer',
            'reversed_at' => 'immutable_datetime',
            'reversed_by' => 'integer',
        ];
    }
}
