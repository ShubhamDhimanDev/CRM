<?php

namespace App\Modules\Payments\Models;

use App\Models\User;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Payments\Database\Factories\PaymentCheckoutFactory;
use App\Modules\Payments\Enums\CheckoutStatus;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One visit to a gateway's payment page (DES-0011 "Payments", #46), or one
 * payment on a card reader, which has a `reader_id` (DES-0040, #47). Morph
 * alias `payments.checkout`.
 *
 * Saved before the gateway is called, so `external_id` is null at first. It
 * never proves a payment; only the gateway's webhook does.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $gateway
 * @property string|null $external_id
 * @property string|null $reader_id
 * @property string|null $reader_name
 * @property Money $amount
 * @property string $currency
 * @property CheckoutStatus $status
 * @property string|null $failure_reason
 * @property CarbonImmutable|null $expires_at
 * @property int|null $started_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Invoice $invoice
 * @property-read User|null $starter
 */
#[Fillable(['invoice_id', 'gateway', 'external_id', 'reader_id', 'reader_name', 'amount', 'currency', 'status', 'failure_reason', 'expires_at', 'started_by'])]
#[UseFactory(PaymentCheckoutFactory::class)]
class PaymentCheckout extends Model
{
    /** @use HasFactory<PaymentCheckoutFactory> */
    use HasFactory;

    public const string ALIAS = 'payments.checkout';

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Who took the payment on a card reader.
     *
     * @return BelongsTo<User, $this>
     */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'amount' => AsMoney::rounded(),
            'status' => CheckoutStatus::class,
            'expires_at' => 'immutable_datetime',
            'started_by' => 'integer',
        ];
    }
}
