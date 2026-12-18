<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Database\Factories\TeamFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A team, branch or region in the install's team tree (ADR-0009 section 3,
 * DES-0003 "Teams and users"). Teams are visibility data only, never tenancy:
 * no global scope, no team id in cache keys of other modules or job context
 * (ADR-0004).
 *
 * The tree hangs on `parent_id` (at most `MAX_DEPTH` levels, no cycles).
 * Teams are archived, never deleted (A6); an archived team keeps the
 * visibility of its old records. Teams and memberships are changed only
 * through Platform Actions, which enforce the tree and delegation rules,
 * write the audit log and invalidate the visible-team cache. Morph alias
 * `platform.team` (DES-0003 A9).
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property int|null $parent_id
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Team|null $parent
 * @property-read Collection<int, Team> $children
 * @property-read Collection<int, User> $members
 */
#[Fillable(['name', 'type', 'parent_id'])]
#[UseFactory(TeamFactory::class)]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * The deepest a team may sit in the tree; a root team is at depth 1
     * (DES-0003 "Teams and users").
     */
    public const int MAX_DEPTH = 5;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Team, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The team's members; `is_manager` marks the team's managers (escalation
     * and team alerts).
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('is_manager')
            ->withTimestamps();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'archived_at' => 'datetime',
        ];
    }
}
