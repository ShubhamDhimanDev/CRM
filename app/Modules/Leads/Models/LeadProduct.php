<?php

namespace App\Modules\Leads\Models;

use App\Modules\Catalogue\Models\CatalogueItem;
use App\Modules\Leads\Database\Factories\LeadProductFactory;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product a customer asked about (DES-0032, #3), written by
 * `RecordLeadProducts`. `name` is the name at that time; without an item it
 * is what the website said, for a product that is not in the catalogue.
 *
 * @property int $id
 * @property int $deal_id
 * @property int|null $catalogue_item_id
 * @property string $name
 * @property CarbonImmutable $created_at
 * @property-read Deal $deal
 * @property-read CatalogueItem|null $item
 */
#[Fillable(['deal_id', 'catalogue_item_id', 'name', 'created_at'])]
#[UseFactory(LeadProductFactory::class)]
class LeadProduct extends Model
{
    /** @use HasFactory<LeadProductFactory> */
    use HasFactory;

    public const int NAME_MAX = 255;

    public $timestamps = false;

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * @return BelongsTo<CatalogueItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(CatalogueItem::class, 'catalogue_item_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'catalogue_item_id' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
