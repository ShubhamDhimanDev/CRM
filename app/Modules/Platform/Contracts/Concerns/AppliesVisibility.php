<?php

namespace App\Modules\Platform\Contracts\Concerns;

use App\Models\User;
use App\Modules\Platform\Contracts\HasVisibility;
use App\Modules\Platform\Contracts\RecordVisibility;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Gives a model the `visibleTo($user, '<module>.<resource>.view')` local
 * scope (ADR-0009 section 4, DES-0003 "Record visibility") and the default
 * columns of `HasVisibility`: owner `owner_id`, team `team_id`. Override
 * `visibilityOwnerColumns()` or `visibilityTeamColumn()` to change them.
 *
 * | Scope | Constraint                                                            |
 * | ----- | --------------------------------------------------------------------- |
 * | none  | no rows                                                               |
 * | own   | any owner column holds the user's id                                  |
 * | team  | `own`, or the team column is one of the user's visible team ids       |
 * | all   | none                                                                  |
 *
 * A local scope only, never a global one: teams are not tenancy (ADR-0004).
 *
 * @phpstan-require-implements HasVisibility
 *
 * @mixin Model
 */
trait AppliesVisibility
{
    /**
     * @return list<string>
     */
    public function visibilityOwnerColumns(): array
    {
        return ['owner_id'];
    }

    public function visibilityTeamColumn(): ?string
    {
        return 'team_id';
    }

    /**
     * Only the records the user reaches for the scoped ability.
     *
     * @param  Builder<static>  $query
     * @param  string  $permission  The scoped ability without a scope, for example `pipelines.deal.view`
     */
    public function scopeVisibleTo(Builder $query, User $user, string $permission): void
    {
        $visibility = app(RecordVisibility::class);
        $scope = $visibility->scopeFor($user, $permission);

        if ($scope === VisibilityScope::All) {
            return;
        }

        $ownerColumns = $scope === null ? [] : $this->visibilityOwnerColumns();
        $teamColumn = $scope === VisibilityScope::Team ? $this->visibilityTeamColumn() : null;
        $teamIds = $teamColumn === null ? [] : $visibility->visibleTeamIds($user);

        if ($ownerColumns === [] && $teamIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $visible) use ($user, $ownerColumns, $teamColumn, $teamIds): void {
            foreach ($ownerColumns as $column) {
                $visible->orWhere($visible->qualifyColumn($column), $user->id);
            }

            if ($teamColumn !== null && $teamIds !== []) {
                $visible->orWhereIn($visible->qualifyColumn($teamColumn), $teamIds);
            }
        });
    }
}
