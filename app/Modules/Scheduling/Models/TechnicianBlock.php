<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Scheduling\Database\Factories\TechnicianBlockFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A time a technician cannot be booked (DES-0010). Morph alias
 * `scheduling.technician_block`.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $reason
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'starts_at', 'ends_at', 'reason', 'created_by'])]
#[UseFactory(TechnicianBlockFactory::class)]
class TechnicianBlock extends Model
{
    /** @use HasFactory<TechnicianBlockFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'scheduling.technician_block';

    /**
     * How long a block can be; the overlap queries rely on it.
     */
    public const int DAYS_MAX = 31;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditLabel(): ?string
    {
        return $this->user->name;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'created_by' => 'integer',
        ];
    }
}
