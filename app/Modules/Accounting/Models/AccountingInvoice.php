<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\SyncStatus;
use App\Modules\Billing\Models\Invoice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How the last try to send an invoice ended (DES-0035). Morph alias
 * `accounting.invoice`.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $system
 * @property string $organisation_id
 * @property SyncStatus $status
 * @property string|null $message For staff
 * @property CarbonImmutable $checked_at When the last try started
 * @property CarbonImmutable|null $synced_at When everything was there last
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Invoice $invoice
 */
#[Fillable(['invoice_id', 'system', 'organisation_id', 'status', 'message', 'checked_at', 'synced_at'])]
class AccountingInvoice extends Model
{
    public const string ALIAS = 'accounting.invoice';

    /**
     * The width of `message`.
     */
    public const int MESSAGE_MAX = 500;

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
            'status' => SyncStatus::class,
            'checked_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
