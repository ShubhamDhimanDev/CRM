import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import type { TeamTreeNode } from '@/lib/team-tree';

export type TeamMembership = {
    teams: number[];
    managed_teams: number[];
    primary_team_id: number | null;
};

type Props = {
    /** The teams on offer, every team followed by its sub-teams. */
    teams: TeamTreeNode[];
    value: TeamMembership;
    onChange: (value: TeamMembership) => void;
    /** Whether the person can be made a manager of a team here. */
    withManagers?: boolean;
    emptyText: string;
    error?: string;
};

/**
 * Which teams a person is in, which one is their primary team and, when
 * asked for, which they manage. Someone with teams always has one primary
 * team, so the first chosen team becomes it.
 */
export function TeamMembershipFields({
    teams,
    value,
    onChange,
    withManagers = false,
    emptyText,
    error,
}: Props) {
    function toggleTeam(id: number, isMember: boolean) {
        const chosen = isMember
            ? [...value.teams, id]
            : value.teams.filter((teamId) => teamId !== id);

        onChange({
            teams: chosen,
            managed_teams: value.managed_teams.filter((teamId) =>
                chosen.includes(teamId),
            ),
            primary_team_id:
                value.primary_team_id !== null &&
                chosen.includes(value.primary_team_id)
                    ? value.primary_team_id
                    : (chosen[0] ?? null),
        });
    }

    function toggleManager(id: number, isManager: boolean) {
        onChange({
            ...value,
            managed_teams: isManager
                ? [...value.managed_teams, id]
                : value.managed_teams.filter((teamId) => teamId !== id),
        });
    }

    return (
        <fieldset
            className="grid min-w-0 gap-2"
            aria-describedby={error ? 'teams-error' : undefined}
            data-invalid={error ? true : undefined}
        >
            <legend className="mb-2 text-sm font-medium">Teams</legend>
            {teams.length === 0 ? (
                <p className="text-sm text-muted-foreground">{emptyText}</p>
            ) : (
                <ul className="max-h-72 divide-y overflow-y-auto rounded-md border">
                    {teams.map((team) => {
                        const isMember = value.teams.includes(team.id);

                        return (
                            <li
                                key={team.id}
                                className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-3 py-2 text-sm"
                            >
                                <label
                                    className="flex min-w-0 items-center gap-2"
                                    style={{
                                        paddingInlineStart: `${team.depth - 1}rem`,
                                    }}
                                >
                                    <Checkbox
                                        checked={isMember}
                                        onCheckedChange={(checked) =>
                                            toggleTeam(
                                                team.id,
                                                checked === true,
                                            )
                                        }
                                    />
                                    <span className="min-w-0 break-words">
                                        {team.name}
                                        {team.isArchived && ' (archived)'}
                                    </span>
                                </label>
                                {isMember && (
                                    <span className="flex items-center gap-4">
                                        {withManagers && (
                                            <label className="flex items-center gap-1.5">
                                                <Checkbox
                                                    checked={value.managed_teams.includes(
                                                        team.id,
                                                    )}
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggleManager(
                                                            team.id,
                                                            checked === true,
                                                        )
                                                    }
                                                />
                                                Manager
                                                <span className="sr-only">
                                                    {' '}
                                                    of {team.name}
                                                </span>
                                            </label>
                                        )}
                                        <label className="flex items-center gap-1.5">
                                            <input
                                                type="radio"
                                                name="primary-team"
                                                className="size-4 accent-primary"
                                                checked={
                                                    value.primary_team_id ===
                                                    team.id
                                                }
                                                onChange={() =>
                                                    onChange({
                                                        ...value,
                                                        primary_team_id:
                                                            team.id,
                                                    })
                                                }
                                            />
                                            Primary
                                            <span className="sr-only">
                                                {' '}
                                                team: {team.name}
                                            </span>
                                        </label>
                                    </span>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            <InputError id="teams-error" role="alert" message={error} />
        </fieldset>
    );
}
