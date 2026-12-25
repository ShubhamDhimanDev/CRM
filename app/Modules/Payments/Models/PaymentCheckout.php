<?php

namespace App\Modules\Payments\Models;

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
 * One visit to a gateway's payment page (DES-0011 "Payments", #46). Morph
 * alias `payments.checkout`.
 *
 * Saved before the gateway is called, so `external_id` is null at first. It
 * never proves a payment; only the gateway's webhook does.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $gateway
 * @property string|null $external_id
 * @property Money $amount
 * @property string $currency
 * @property CheckoutStatus $status
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Invoice $invoice
 */
#[Fillable(['invoice_id', 'gateway', 'external_id', 'amount', 'currency', 'status', 'expires_at'])]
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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'invoice_id' => 'integer',
            'amount' => AsMoney::rounded(),
            'status' => CheckoutStatus::class,
            'expires_at' => 'immutable_datetime',
        ];
    }
}
