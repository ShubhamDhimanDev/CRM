<?php

namespace App\Modules\Catalogue\Models;

use App\Models\User;
use App\Modules\Catalogue\Database\Factories\PromotionFactory;
use App\Modules\Catalogue\Enums\ItemType;
use App\Modules\Catalogue\Enums\PromotionKind;
use App\Modules\Catalogue\Enums\PromotionScope;
use App\Modules\Catalogue\Enums\PromotionStatus;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Data\Casts\AsMoney;
use App\Modules\Platform\Data\Currency;
use App\Modules\Platform\Data\Decimal;
use App\Modules\Platform\Data\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A promotion that new quotes take by themselves (DES-0027, #40). Morph alias
 * `catalogue.promotion`. Switched off, never deleted.
 *
 * Only the columns of its kind are filled. `amount_off` is in the price basis
 * of the catalogue, with tax or without. `starts_on` and `ends_on` are
 * `Y-m-d` days of the business, both included.
 *
 * @property int $id
 * @property string $name
 * @property PromotionKind $kind
 * @property int|null $buy_quantity
 * @property int|null $pay_quantity
 * @property Money|null $amount_off
 * @property numeric-string|null $percent
 * @property PromotionScope $scope
 * @property string $starts_on
 * @property string|null $ends_on
 * @property bool $is_active
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, CatalogueItem> $items
 * @property-read User|null $updater
 */
#[Fillable(['name', 'kind', 'buy_quantity', 'pay_quantity', 'amount_off', 'percent', 'scope', 'starts_on', 'ends_on', 'is_active', 'created_by', 'updated_by'])]
#[UseFactory(PromotionFactory::class)]
class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'catalogue.promotion';

    public const string UPDATE_PERMISSION = 'catalogue.promotion.update';

    protected $table = 'catalogue_promotions';

    /**
     * The items it is limited to, when its scope is `items`.
     *
     * @return BelongsToMany<CatalogueItem, $this>
     */
    public function items(): BelongsToMany
    {
        return $this->belongsToMany(CatalogueItem::class, 'catalogue_promotion_items', 'promotion_id', 'catalogue_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * @param  string  $today  `Y-m-d` as the business counts days
     */
    public function status(string $today): PromotionStatus
    {
        return match (true) {
            ! $this->is_active => PromotionStatus::Off,
            $this->ends_on !== null && substr($this->ends_on, 0, 10) < $today => PromotionStatus::Ended,
            substr($this->starts_on, 0, 10) > $today => PromotionStatus::Scheduled,
            default => PromotionStatus::Running,
        };
    }

    public function isFor(CatalogueItem $item): bool
    {
        return match ($this->scope) {
            PromotionScope::All => true,
            PromotionScope::Products => $item->type === ItemType::Product,
            PromotionScope::Services => $item->type === ItemType::Service,
            PromotionScope::Items => $this->items->contains($item),
        };
    }

    /**
     * What it takes off a line, rounded; never more than the line is worth.
     * Zero when the line has too few, and for a first-order promotion, which
     * is for the whole quote.
     *
     * @param  numeric-string  $quantity
     */
    public function discountOn(Money $unitPrice, string $quantity, Currency $currency): Money
    {
        if ($this->kind === PromotionKind::BuyPay && $this->buy_quantity !== null && $this->pay_quantity !== null) {
            $free = (new Decimal($quantity))->div($this->buy_quantity, 0)->mul($this->buy_quantity - $this->pay_quantity);

            return $unitPrice->times($free->value)->rounded($currency);
        }

        if ($this->kind === PromotionKind::AmountOff && $this->amount_off !== null) {
            $each = $this->amount_off->compare($unitPrice) > 0 ? $unitPrice : $this->amount_off;

            return $each->times($quantity)->rounded($currency);
        }

        return Money::zero();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PromotionKind::class,
            'buy_quantity' => 'integer',
            'pay_quantity' => 'integer',
            'amount_off' => AsMoney::class,
            'percent' => 'decimal:4',
            'scope' => PromotionScope::class,
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
