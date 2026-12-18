<?php

namespace App\Modules\Platform\Data;

/**
 * The editable fields of a team, for `Actions\CreateTeam` and `Actions\UpdateTeam`.
 * The parent is changed only with `Actions\MoveTeam`.
 */
final readonly class TeamData
{
    /**
     * @param  string  $name  At most 100 characters; unique among the active teams under the same parent, in any letter case
     * @param  string  $type  The admin-defined label, at most 50 characters, for example `branch`, `region` or `team`
     */
    public function __construct(
        public string $name,
        public string $type,
    ) {}

    /**
     * The values as stored on the team.
     *
     * @return array{name: string, type: string}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->type,
        ];
    }
}
