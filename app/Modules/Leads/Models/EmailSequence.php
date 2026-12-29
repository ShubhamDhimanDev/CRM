<?php

namespace App\Modules\Leads\Models;

use App\Modules\Leads\Database\Factories\EmailSequenceFactory;
use App\Modules\Pipelines\Models\PipelineStage;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Emails a customer gets while their deal stays in a stage (DES-0025, #54).
 * Morph alias `leads.email_sequence`. Written by `Actions\SaveEmailSequence`,
 * which also keeps the automation rule `ruleKey()` that plans the emails.
 *
 * @property int $id
 * @property string $name
 * @property int $stage_id
 * @property bool $stops_on_reply
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read PipelineStage $stage
 * @property-read Collection<int, EmailSequenceEmail> $emails
 */
#[Fillable(['name', 'stage_id', 'stops_on_reply', 'is_active', 'archived_at'])]
#[UseFactory(EmailSequenceFactory::class)]
class EmailSequence extends Model
{
    /** @use HasFactory<EmailSequenceFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.email_sequence';

    public const string PERMISSION = 'leads.email_sequence.update';

    /**
     * What the keys of the automation rules of all sequences start with.
     */
    public const string RULE_PREFIX = 'leads.email_sequence_';

    public function ruleKey(): string
    {
        return self::RULE_PREFIX.$this->id;
    }

    /**
     * @return BelongsTo<PipelineStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    /**
     * In the order they are sent.
     *
     * @return HasMany<EmailSequenceEmail, $this>
     */
    public function emails(): HasMany
    {
        return $this->hasMany(EmailSequenceEmail::class)->orderBy('position');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stage_id' => 'integer',
            'stops_on_reply' => 'boolean',
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
