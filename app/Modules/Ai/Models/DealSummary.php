<?php

namespace App\Modules\Ai\Models;

use App\Models\User;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The last summary of a deal (DES-0045). Morph alias `ai.deal_summary`.
 *
 * `text` is encrypted, as the chats and emails it was written from are.
 * Whether it may still be shown is decided by `Queries\SummaryOfDeal`.
 *
 * @property int $id
 * @property int $deal_id
 * @property bool $includes_chats
 * @property string $text
 * @property list<int> $email_thread_ids The conversations it was written from
 * @property int|null $written_for Who asked for it
 * @property CarbonImmutable $written_at When what it was written from was read
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Deal $deal
 * @property-read User|null $requester
 */
#[Fillable(['deal_id', 'includes_chats', 'text', 'email_thread_ids', 'written_for', 'written_at'])]
class DealSummary extends Model
{
    public const string ALIAS = 'ai.deal_summary';

    /**
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_for');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'deal_id' => 'integer',
            'includes_chats' => 'boolean',
            'text' => 'encrypted',
            'email_thread_ids' => 'array',
            'written_for' => 'integer',
            'written_at' => 'immutable_datetime',
        ];
    }
}
