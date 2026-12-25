<?php

namespace App\Modules\Catalogue\Models;

use App\Models\User;
use App\Modules\Catalogue\Data\PriceAdjustment;
use App\Modules\Catalogue\Database\Factories\CataloguePriceChangeFactory;
use App\Modules\Catalogue\Enums\PriceChangeStatus;
use App\Modules\Catalogue\Enums\PriceOperation;
use App\Modules\Catalogue\Enums\PriceTarget;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One bulk price change (DES-0009 "Catalogue", #38). Morph alias
 * `catalogue.price_change`.
 *
 * `filters` holds the `filters` and `search` of the list the change was
 * started from, `value` a percentage or an amount. Items are changed in `id`
 * order; `processed_until_id` is the last one done, so a retried run changes
 * none twice. Of `total_count` items found at the start, `processed_count`
 * are done and `item_count` got another price.
 *
 * @property int $id
 * @property array<array-key, mixed> $filters
 * @property PriceTarget $target
 * @property PriceOperation $operation
 * @property numeric-string $value
 * @property PriceChangeStatus $status
 * @property int $processed_until_id
 * @property int $total_count
 * @property int $processed_count
 * @property int $item_count
 * @property string|null $failure_reason
 * @property int $started_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $starter
 */
#[Fillable(['filters', 'target', 'operation', 'value', 'status', 'processed_until_id', 'total_count', 'processed_count', 'item_count', 'failure_reason', 'started_by', 'started_at', 'finished_at'])]
#[UseFactory(CataloguePriceChangeFactory::class)]
class CataloguePriceChange extends Model
{
    /** @use HasFactory<CataloguePriceChangeFactory> */
    use HasFactory;

    public const string ALIAS = 'catalogue.price_change';

    /**
     * An open run that did nothing for this long has lost its worker.
     */
    public const int IDLE_MINUTES = 15;

    public function isOpen(): bool
    {
        return in_array($this->status, PriceChangeStatus::open(), true);
    }

    /**
     * Whether it can go on where it stopped: it failed, or no worker has
     * touched it for a while.
     */
    public function canResume(): bool
    {
        return $this->status === PriceChangeStatus::Failed
            || ($this->isOpen() && $this->updated_at?->addMinutes(self::IDLE_MINUTES)->isPast() === true);
    }

    public function adjustment(): PriceAdjustment
    {
        return new PriceAdjustment($this->target, $this->operation, $this->value);
    }

    /**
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
            'filters' => 'array',
            'target' => PriceTarget::class,
            'operation' => PriceOperation::class,
            'value' => 'decimal:4',
            'status' => PriceChangeStatus::class,
            'processed_until_id' => 'integer',
            'total_count' => 'integer',
            'processed_count' => 'integer',
            'item_count' => 'integer',
            'started_by' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }
}
