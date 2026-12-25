<?php

namespace App\Modules\Activities\Models;

use App\Models\User;
use App\Modules\Activities\Database\Factories\TaskFactory;
use App\Modules\Activities\Enums\TaskStatus;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Platform\Contracts\Concerns\AppliesVisibility;
use App\Modules\Platform\Contracts\Concerns\RecordsAudit;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A task (DES-0007 "Activities", #28, K16). Morph alias `activities.task`.
 *
 * A scoped record: its owner (the assignee) and its creator both reach it
 * through `own` scope, and its team through `team` scope. `type` is a key
 * from the `activities.task_types` setting. A task without a time is due at
 * the end of its day in the install timezone (`due_has_time` false).
 * Automation tasks carry (`origin`, `origin_ref`); a deleted one keeps its
 * key, so the step that created it never creates it again (K16).
 *
 * @property int $id
 * @property string $title
 * @property string $type
 * @property string|null $description
 * @property CarbonImmutable|null $due_at
 * @property bool $due_has_time
 * @property TaskStatus $status
 * @property int $owner_id
 * @property int|null $team_id
 * @property string|null $context_type
 * @property int|null $context_id
 * @property int|null $contact_id
 * @property string|null $origin
 * @property string|null $origin_ref
 * @property CarbonImmutable|null $completed_at
 * @property int|null $completed_by
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read User $owner
 * @property-read Team|null $team
 * @property-read Model|null $context
 * @property-read Contact|null $contact
 * @property-read User|null $completer
 * @property-read User|null $creator
 */
#[Fillable(['title', 'type', 'description', 'due_at', 'due_has_time', 'status', 'owner_id', 'team_id', 'context_type', 'context_id', 'contact_id', 'origin', 'origin_ref', 'completed_at', 'completed_by', 'cancel_reason', 'created_by'])]
#[UseFactory(TaskFactory::class)]
class Task extends Model implements HasVisibility
{
    /** @use HasFactory<TaskFactory> */
    use AppliesVisibility, HasFactory, RecordsAudit, SoftDeletes;

    public const string ALIAS = 'activities.task';

    public const string VIEW_PERMISSION = 'activities.task.view';

    public const string CREATE_PERMISSION = 'activities.task.create';

    public const string UPDATE_PERMISSION = 'activities.task.update';

    public const string DELETE_PERMISSION = 'activities.task.delete';

    /**
     * The assignee and the creator both reach the task through `own` scope.
     *
     * @return list<string>
     */
    public function visibilityOwnerColumns(): array
    {
        return ['owner_id', 'created_by'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * The record it is about, usually a deal.
     *
     * @return MorphTo<Model, $this>
     */
    public function context(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Open and due before now.
     */
    public function isOverdue(): bool
    {
        return $this->status === TaskStatus::Open && $this->due_at !== null && $this->due_at->isPast();
    }

    public function auditLabel(): ?string
    {
        return $this->title;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'due_has_time' => 'boolean',
            'status' => TaskStatus::class,
            'owner_id' => 'integer',
            'team_id' => 'integer',
            'context_id' => 'integer',
            'contact_id' => 'integer',
            'completed_at' => 'immutable_datetime',
            'completed_by' => 'integer',
            'created_by' => 'integer',
        ];
    }
}
