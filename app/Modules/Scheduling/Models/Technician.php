<?php

namespace App\Modules\Scheduling\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Scheduling\Database\Factories\TechnicianFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user who can be booked (DES-0010 B1). Morph alias
 * `scheduling.technician`. Bookings and blocks refer to the user, not to this
 * row.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $colour
 * @property int $position
 * @property int|null $vehicle_id The usual one
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Vehicle|null $vehicle
 */
#[Fillable(['user_id', 'colour', 'position', 'vehicle_id', 'is_active'])]
#[UseFactory(TechnicianFactory::class)]
class Technician extends Model
{
    /** @use HasFactory<TechnicianFactory> */
    use HasFactory, RecordsAudit;

    public const string ALIAS = 'scheduling.technician';

    public const string UPDATE_PERMISSION = 'scheduling.technician.update';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * Those who can get new bookings: active, as a user too.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function bookable(Builder $query): void
    {
        $query->where('is_active', true)->whereRelation('user', 'deactivated_at', null);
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
            'position' => 'integer',
            'vehicle_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
