<?php

namespace App\Modules\Platform\Models;

use App\Models\User;
use App\Modules\Platform\Contracts\Concerns\ComparesJsonContent;
use App\Modules\Platform\Database\Factories\SavedViewFactory;
use App\Modules\Platform\Enums\SavedViewVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved list state (DES-0005 "Saved views"). Morph alias
 * `platform.saved_view`.
 *
 * `filters`, `columns` and `sort` hold keys, operators and values only
 * (JSON, never queried), so a view survives refactors; keys that no longer
 * resolve are skipped and reported when the view is opened, and kept until
 * it is saved again. A personal view belongs to its owner only; a shared
 * one is seen by everyone who can view the list and changed only with
 * `platform.saved_view.share` (audited). Opening a view never widens
 * access: the list still applies `visibleTo` (C9). Pack-seeded shared views
 * have a `key` and no owner.
 *
 * @property int $id
 * @property string $list_key
 * @property string|null $key
 * @property string $name
 * @property SavedViewVisibility $visibility
 * @property int|null $owner_id
 * @property list<array{filter: string, operator: string, value?: string|list<string>}> $filters
 * @property list<string> $columns
 * @property array{column: string, direction: 'asc'|'desc'}|null $sort
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $owner
 */
#[Fillable(['list_key', 'key', 'name', 'visibility', 'owner_id', 'filters', 'columns', 'sort', 'position'])]
#[UseFactory(SavedViewFactory::class)]
class SavedView extends Model
{
    /**
     * The ability to create shared views (DES-0005 "Saved views").
     */
    public const string SHARE_PERMISSION = 'platform.saved_view.share';

    /** @use HasFactory<SavedViewFactory> */
    use ComparesJsonContent, HasFactory;

    public const string ALIAS = 'platform.saved_view';

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function isShared(): bool
    {
        return $this->visibility === SavedViewVisibility::Shared;
    }

    /**
     * Whether the user may open it: shared, or their own.
     */
    public function isVisibleTo(User $user): bool
    {
        return $this->isShared() || $this->owner_id === $user->id;
    }

    /**
     * The views of a list the user may open: shared ones by position, then
     * the user's own by name.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function openableBy(Builder $query, User $user, string $listKey): void
    {
        $query->where('list_key', $listKey)
            ->where(fn (Builder $visible): Builder => $visible
                ->where('visibility', SavedViewVisibility::Shared)
                ->orWhere('owner_id', $user->id))
            ->orderByRaw('CASE WHEN visibility = ? THEN 0 ELSE 1 END', [SavedViewVisibility::Shared->value])
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * The view as the page's `views` prop expects it.
     *
     * @return array{id: int, name: string, visibility: string, filters: list<array{filter: string, operator: string, value?: string|list<string>}>, sort: array{column: string, direction: 'asc'|'desc'}|null, columns: list<string>}
     */
    public function toListProps(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'visibility' => $this->visibility->value,
            'filters' => $this->filters,
            'sort' => $this->sort,
            'columns' => $this->columns,
        ];
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visibility' => SavedViewVisibility::class,
            'owner_id' => 'integer',
            'filters' => 'array',
            'columns' => 'array',
            'sort' => 'array',
            'position' => 'integer',
        ];
    }
}
