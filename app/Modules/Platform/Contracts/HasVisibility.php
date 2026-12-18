<?php

namespace App\Modules\Platform\Contracts;

/**
 * A model whose records are reached through own/team/all scopes (ADR-0009
 * section 4, DES-0003 "Record visibility").
 *
 * Use it together with the `Concerns\AppliesVisibility` trait, which gives
 * the defaults below and the `visibleTo($user, '<module>.<resource>.view')`
 * local scope. Never add a global scope for visibility: teams are not
 * tenancy (ADR-0004).
 */
interface HasVisibility
{
    /**
     * The columns that hold the responsible users; a user reaches a record
     * through `own` scope when any of them holds their id. Default
     * `['owner_id']`; a module may add, for example, `assigned_to_id`.
     *
     * @return list<string>
     */
    public function visibilityOwnerColumns(): array;

    /**
     * The column that holds the record's team, reached through `team` scope;
     * null when the records carry no team. Default `team_id`.
     */
    public function visibilityTeamColumn(): ?string;
}
