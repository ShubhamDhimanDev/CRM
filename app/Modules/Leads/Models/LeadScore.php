<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\LeadScoreFactory;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How promising a deal is (DES-0021 "Scoring", #18): 0 to 100 points, the key
 * of its band in `leads.scoring` and what gave the points. One row per deal,
 * written by `ScoreLeads` while the deal is open; a closed deal keeps its
 * last score. `alerted_at` is when the managers were told (#25).
 *
 * @property int $id
 * @property int $deal_id
 * @property int $score
 * @property string $band
 * @property list<array{label: string, points: int}> $reasons
 * @property CarbonImmutable|null $alerted_at
 * @property CarbonImmutable $scored_at
 * @property-read Deal $deal
 */
#[Fillable(['deal_id', 'score', 'band', 'reasons', 'alerted_at', 'scored_at'])]
#[UseFactory(LeadScoreFactory::class)]
class LeadScore extends Model
{
    /** @use HasFactory<LeadScoreFactory> */
    use HasFactory;

    public $timestamps = false;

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
            'score' => 'integer',
            'reasons' => 'array',
            'alerted_at' => 'immutable_datetime',
            'scored_at' => 'immutable_datetime',
        ];
    }
}
