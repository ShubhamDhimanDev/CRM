import { useForm } from '@inertiajs/react';
import { updateTeams } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { FormDialog } from '@/components/admin/form-dialog';
import { TeamMembershipFields } from '@/components/admin/users/team-membership-fields';
import type { TeamMembership } from '@/components/admin/users/team-membership-fields';
import { errorWithin } from '@/lib/form-errors';
import { buildTeamTree, flattenTeamTree } from '@/lib/team-tree';
import type { TeamSummary, UserSummary } from '@/types';

type Props = {
    user: UserSummary;
    teams: TeamSummary[];
    /** Active teams the user may add people to. */
    joinableTeamIds: number[];
    /** Only an Owner; everyone else is told about the limit. */
    canAddToAnyTeam: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Changes a user's teams, the teams they manage and their primary team. */
export function UserTeamsDialog({
    user,
    teams,
    joinableTeamIds,
    canAddToAnyTeam,
    onClose,
    onReturnFocus,
}: Props) {
    const currentIds = user.teams.map(({ id }) => id);
    const form = useForm<TeamMembership>({
        teams: currentIds,
        managed_teams: user.teams
            .filter(({ isManager }) => isManager)
            .map(({ id }) => id),
        primary_team_id: user.primaryTeamId,
    });

    // Someone may stay in a team they could not be added to: an archived
    // one, or one that is not the user's own.
    const offered = flattenTeamTree(
        buildTeamTree(
            teams.filter(
                ({ id }) =>
                    joinableTeamIds.includes(id) || currentIds.includes(id),
            ),
        ),
    );

    return (
        <FormDialog
            title={`Teams of ${user.name}`}
            description={`Members can see the records of their teams and the teams under them when their role allows it.${canAddToAnyTeam ? '' : ' You can only add people to your own teams and the teams under them.'}`}
            submitLabel="Save teams"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(updateTeams(user.id), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <TeamMembershipFields
                teams={offered}
                value={form.data}
                onChange={(value) => form.setData(value)}
                withManagers
                emptyText={
                    canAddToAnyTeam
                        ? 'There are no teams yet.'
                        : 'You are not in a team, so there is none to choose.'
                }
                error={
                    errorWithin(form.errors, 'teams') ??
                    errorWithin(form.errors, 'managed_teams') ??
                    form.errors.primary_team_id
                }
            />
        </FormDialog>
    );
}
