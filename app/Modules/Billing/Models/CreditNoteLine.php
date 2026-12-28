<?php

namespace App\Modules\Billing\Models;

use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a credit note takes off one line of the invoice (DES-0023). Text and
 * tax rate are copies of that line.
 *
 * @property int $id
 * @property int $credit_note_id
 * @property int $invoice_line_id
 * @property int $position
 * @property string|null $sku
 * @property string $description
 * @property string $tax_rate_key
 * @property string $tax_name
 * @property numeric-string $tax_percent
 * @property Money $net
 * @property Money $tax
 * @property Money $total
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read CreditNote $creditNote
 */
#[Fillable(['credit_note_id', 'invoice_line_id', 'position', 'sku', 'description', 'tax_rate_key', 'tax_name', 'tax_percent', 'net', 'tax', 'total'])]
class CreditNoteLine extends Model
{
    /**
     * @return BelongsTo<CreditNote, $this>
     */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function taxRate(): DocumentTaxRate
    {
        return new DocumentTaxRate($this->tax_rate_key, $this->tax_name, $this->tax_percent);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'credit_note_id' => 'integer',
            'invoice_line_id' => 'integer',
            'position' => 'integer',
            'tax_percent' => 'decimal:4',
            'net' => AsMoney::rounded(),
            'tax' => AsMoney::rounded(),
            'total' => AsMoney::rounded(),
        ];
    }
}
