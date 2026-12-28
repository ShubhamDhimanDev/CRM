<?php

namespace App\Modules\Leads\Models;

use App\Models\User;
use App\Modules\Leads\Database\Factories\AssignmentRuleFactory;
use App\Modules\Leads\Enums\AssignmentStrategy;
use App\Modules\Platform\Contracts\Concerns\ComparesJsonContent;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An auto-assignment rule (DES-0007 "Leads", #17). Morph alias
 * `leads.assignment_rule`. Active rules are tried by `position`; the first
 * whose `conditions` match (`AssignmentConditions`: pipelines, sources,
 * service areas and channels; empty matches every lead) picks the owner.
 *
 * Round-robin moves `last_assigned_user_id` under a lock on this row, so two
 * leads at once never get the same pointer. `team_id` is the team to set;
 * null means the assignee's primary team. Archived, never deleted.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $position
 * @property array<string, list<int|string>> $conditions
 * @property AssignmentStrategy $strategy
 * @property int|null $team_id
 * @property int|null $last_assigned_user_id
 * @property bool $is_active
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Team|null $team
 * @property-read User|null $lastAssignedUser
 * @property-read Collection<int, User> $users
 */
#[Fillable(['key', 'name', 'position', 'conditions', 'strategy', 'team_id', 'last_assigned_user_id', 'is_active', 'archived_at'])]
#[UseFactory(AssignmentRuleFactory::class)]
class AssignmentRule extends Model
{
    /** @use HasFactory<AssignmentRuleFactory> */
    use ComparesJsonContent, HasFactory, RecordsAudit;

    public const string ALIAS = 'leads.assignment_rule';

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastAssignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_assigned_user_id');
    }

    /**
     * The users it hands leads to, in rotation order.
     *
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'assignment_rule_users')
            ->withPivot('position')
            ->orderByPivot('position')
            ->orderBy('users.id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'conditions' => 'array',
            'strategy' => AssignmentStrategy::class,
            'team_id' => 'integer',
            'last_assigned_user_id' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }
}
