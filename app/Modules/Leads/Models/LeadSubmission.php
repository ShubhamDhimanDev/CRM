<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\LeadSubmissionFactory;
use App\Modules\Leads\Enums\SubmissionStatus;
use App\Modules\Pipelines\Models\Deal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One inbound attempt (DES-0007 "Leads", K8): a form post, an ad-platform
 * lead, a manual entry or an import row, and what became of it. Morph alias
 * `leads.submission`.
 *
 * `payload` holds the received fields without captcha tokens. Pruned in
 * chunks by `model:prune` (scheduled by the Leads provider): rejected attempts after 30 days, the rest after
 * 365, forms a visitor did not finish after 30 too. `is_incomplete` marks
 * those; while `status` is `draft` the visitor may still finish it.
 *
 * @property int $id
 * @property int $source_id
 * @property string|null $external_id
 * @property SubmissionStatus $status
 * @property bool $is_incomplete
 * @property int|null $deal_id
 * @property array<string, mixed> $payload
 * @property string|null $consent_text
 * @property string|null $rejection
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property-read LeadSource $source
 * @property-read Deal|null $deal
 */
#[Fillable(['source_id', 'external_id', 'status', 'is_incomplete', 'deal_id', 'payload', 'consent_text', 'rejection', 'ip_address', 'user_agent', 'received_at', 'processed_at'])]
#[UseFactory(LeadSubmissionFactory::class)]
class LeadSubmission extends Model
{
    /** @use HasFactory<LeadSubmissionFactory> */
    use HasFactory, MassPrunable;

    public const string ALIAS = 'leads.submission';

    /**
     * Rejected attempts and forms that were not finished are kept this many days.
     */
    public const int REJECTED_RETENTION_DAYS = 30;

    /**
     * Every other attempt is kept this many days.
     */
    public const int RETENTION_DAYS = 365;

    public $timestamps = false;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['is_incomplete' => false];

    /**
     * @return BelongsTo<LeadSource, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class);
    }

    /**
     * The deal it created or was added to.
     *
     * @return BelongsTo<Deal, $this>
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class)->withTrashed();
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $query): Builder => $query
            ->where(fn (Builder $rejected): Builder => $rejected
                ->where(fn (Builder $kind): Builder => $kind
                    ->whereIn('status', [SubmissionStatus::RejectedSpam, SubmissionStatus::RejectedInvalid])
                    ->orWhere('is_incomplete', true))
                ->where('received_at', '<', now()->subDays(self::REJECTED_RETENTION_DAYS)))
            ->orWhere('received_at', '<', now()->subDays(self::RETENTION_DAYS)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'status' => SubmissionStatus::class,
            'is_incomplete' => 'boolean',
            'deal_id' => 'integer',
            'payload' => 'array',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
