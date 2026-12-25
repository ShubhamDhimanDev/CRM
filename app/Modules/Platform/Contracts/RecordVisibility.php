<?php

namespace App\Modules\Platform\Contracts;

use App\Models\User;
use App\Modules\Platform\Enums\VisibilityScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Decides which records a user reaches for a scoped permission (ADR-0009
 * section 4, DES-0003 "Record visibility"). Every module's policies call
 * `allows()`; list, search and export queries use the `visibleTo` scope of
 * `Concerns\AppliesVisibility`, which calls `scopeFor()` and
 * `visibleTeamIds()`.
 *
 * Bound per request and per queued job, so the visible team ids are read
 * once and memoised.
 */
interface RecordVisibility
{
    /**
     * The widest scope the user holds for the scoped ability across all
     * their roles: `All` for the active Owner, null when they hold none, the
     * account is deactivated, or the ability's module is switched off.
     *
     * @param  string  $permission  The scoped ability without a scope, for example `pipelines.deal.view`
     *
     * @throws InvalidArgumentException when the ability is not a registered scoped permission
     */
    public function scopeFor(User $user, string $permission): ?VisibilityScope;

    /**
     * Whether the user holds the ability without a record in mind, for a
     * menu item, a button or a page panel: a scoped ability at any scope,
     * any other through the gate. `$user->can()` with a scoped ability's
     * name is always false, because only `.own`, `.team` and `.all` are
     * stored.
     */
    public function permits(User $user, string $permission): bool;

    /**
     * Whether the user reaches the record for the scoped ability: `all`
     * reaches every record, `own` the records where an owner column holds
     * the user's id, `team` also the records whose team is one of
     * `visibleTeamIds()`.
     *
     * @param  string  $permission  The scoped ability without a scope, for example `pipelines.deal.update`
     *
     * @throws InvalidArgumentException when the ability is not a registered scoped permission
     */
    public function allows(User $user, string $permission, Model&HasVisibility $record): bool;

    /**
     * The ids of the user's teams (archived included) and of all their
     * descendant teams, sorted.
     *
     * @return list<int>
     */
    public function visibleTeamIds(User $user): array;
}
