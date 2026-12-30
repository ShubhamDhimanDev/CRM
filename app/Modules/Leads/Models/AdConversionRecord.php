<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Enums\AdConversionEvent;
use App\Modules\Leads\Enums\AdConversionStatus;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An event an ad platform was told about a deal, once per deal (DES-0036,
 * #10). It holds no personal data.
 *
 * @property int $id
 * @property int $deal_id
 * @property string $platform
 * @property AdConversionEvent $event
 * @property AdConversionStatus $status
 * @property string|null $error
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Deal $deal
 */
#[Fillable(['deal_id', 'platform', 'event', 'status', 'error', 'occurred_at', 'sent_at'])]
class AdConversionRecord extends Model
{
    public const int ERROR_MAX = 500;

    protected $table = 'ad_conversions';

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'event' => AdConversionEvent::class,
            'status' => AdConversionStatus::class,
            'occurred_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
