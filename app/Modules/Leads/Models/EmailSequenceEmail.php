<?php

namespace App\Modules\Leads\Models;

use App\Modules\Automation\Enums\OffsetUnit;
use App\Modules\Leads\Database\Factories\EmailSequenceEmailFactory;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One email of a sequence (DES-0025). Morph alias
 * `leads.email_sequence_email`. It waits from the moment the deal entered the
 * stage; `send_at` is a local time of day, for a wait in days. `body` is
 * Markdown with merge tags, like a message template.
 *
 * @property int $id
 * @property int $email_sequence_id
 * @property int $position
 * @property int $wait_value
 * @property OffsetUnit $wait_unit
 * @property string|null $send_at
 * @property string $subject
 * @property string $body
 * @property-read EmailSequence $sequence
 */
#[Fillable(['email_sequence_id', 'position', 'wait_value', 'wait_unit', 'send_at', 'subject', 'body'])]
#[UseFactory(EmailSequenceEmailFactory::class)]
class EmailSequenceEmail extends Model
{
    /** @use HasFactory<EmailSequenceEmailFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.email_sequence_email';

    /**
     * @return BelongsTo<EmailSequence, $this>
     */
    public function sequence(): BelongsTo
    {
        return $this->belongsTo(EmailSequence::class, 'email_sequence_id');
    }

    /**
     * What the key of its messages starts with. A deal gets each email once,
     * also when it enters the stage again.
     */
    public function messageKey(): string
    {
        return "leads.sequence_email:{$this->id}:";
    }

    public function auditLabel(): ?string
    {
        return $this->subject;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_sequence_id' => 'integer',
            'position' => 'integer',
            'wait_value' => 'integer',
            'wait_unit' => OffsetUnit::class,
        ];
    }
}
