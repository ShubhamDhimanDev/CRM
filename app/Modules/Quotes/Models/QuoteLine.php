<?php

namespace App\Modules\Quotes\Models;

use App\Modules\Catalogue\Data\DocumentTaxRate;
use App\Modules\Catalogue\Data\PrintableLine;
use App\Modules\Catalogue\Enums\DiscountType;
use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Money;
use App\Modules\Quotes\Database\Factories\QuoteLineFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a quote (DES-0009 "Quotes").
 *
 * SKU, price, cost and tax rate are copies, so later changes in the
 * catalogue or the settings change nothing. `catalogue_item_id` is null for
 * a line written by hand. `cost_price` is for the margin and never shown to
 * customers. With a `promotion_id` the discount comes from that promotion,
 * not from a person (DES-0027). The amounts come from the calculator.
 *
 * @property int $id
 * @property int $quote_id
 * @property int $position
 * @property int|null $catalogue_item_id
 * @property string|null $sku
 * @property string $description
 * @property numeric-string $quantity
 * @property string|null $unit
 * @property Money $unit_price
 * @property Money|null $cost_price
 * @property DiscountType|null $discount_type
 * @property numeric-string|null $discount_value
 * @property int|null $promotion_id
 * @property string|null $promotion_name
 * @property string $tax_rate_key
 * @property string $tax_name
 * @property numeric-string $tax_percent
 * @property Money $subtotal
 * @property Money $discount
 * @property Money $document_discount_share
 * @property Money $net
 * @property Money $tax
 * @property Money $total
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Quote $quote
 * @property-read CatalogueItem|null $item
 */
#[Fillable(['quote_id', 'position', 'catalogue_item_id', 'sku', 'description', 'quantity', 'unit', 'unit_price', 'cost_price', 'discount_type', 'discount_value', 'promotion_id', 'promotion_name', 'tax_rate_key', 'tax_name', 'tax_percent', 'subtotal', 'discount', 'document_discount_share', 'net', 'tax', 'total'])]
#[UseFactory(QuoteLineFactory::class)]
class QuoteLine extends Model
{
    /** @use HasFactory<QuoteLineFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<CatalogueItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogueItem::class, 'catalogue_item_id');
    }

    /**
     * What documents print of it.
     */
    public function printable(): PrintableLine
    {
        return new PrintableLine(
            description: $this->description,
            sku: $this->sku,
            quantity: $this->quantity,
            unit: $this->unit,
            unitPrice: $this->unit_price,
            taxRate: new DocumentTaxRate($this->tax_rate_key, $this->tax_name, $this->tax_percent),
            subtotal: $this->subtotal,
            discount: $this->discount,
            net: $this->net,
            tax: $this->tax,
            promotion: $this->promotion_name,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quote_id' => 'integer',
            'position' => 'integer',
            'catalogue_item_id' => 'integer',
            'quantity' => 'decimal:4',
            'unit_price' => AsMoney::class,
            'cost_price' => AsMoney::class,
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:4',
            'promotion_id' => 'integer',
            'tax_percent' => 'decimal:4',
            'subtotal' => AsMoney::rounded(),
            'discount' => AsMoney::rounded(),
            'document_discount_share' => AsMoney::rounded(),
            'net' => AsMoney::rounded(),
            'tax' => AsMoney::rounded(),
            'total' => AsMoney::rounded(),
        ];
    }
}
