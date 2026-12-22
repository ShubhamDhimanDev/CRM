<?php

namespace App\Modules\Pipelines\Models;

use App\Modules\Pipelines\Database\Factories\LostReasonFactory;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A reason a deal was lost (DES-0007 "Pipelines", #35, K13). Morph alias
 * `pipelines.lost_reason`. A reason with `requires_note` needs a note when
 * chosen ("Other"). Archived, never deleted.
 *
 * @property int $id
 * @property string $key
 * @property string $label
 * @property bool $requires_note
 * @property int $position
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['key', 'label', 'requires_note', 'position', 'archived_at'])]
#[UseFactory(LostReasonFactory::class)]
class LostReason extends Model
{
    /** @use HasFactory<LostReasonFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'pipelines.lost_reason';

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_note' => 'boolean',
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
