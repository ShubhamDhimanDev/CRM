import { useForm } from '@inertiajs/react';
import { store } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/InvitationController';
import { FormDialog } from '@/components/admin/form-dialog';
import { FormField } from '@/components/admin/form-field';
import { RoleChecklist } from '@/components/admin/users/role-checklist';
import { TeamMembershipFields } from '@/components/admin/users/team-membership-fields';
import { Input } from '@/components/ui/input';
import { controlProps, errorWithin } from '@/lib/form-errors';
import { buildTeamTree, flattenTeamTree } from '@/lib/team-tree';
import type { AssignableRole, TeamSummary } from '@/types';

type Props = {
    roles: AssignableRole[];
    teams: TeamSummary[];
    /** Active teams the user may invite people into. */
    joinableTeamIds: number[];
    /** Only an Owner; decides why there may be no team to choose. */
    canInviteIntoAnyTeam: boolean;
    onClose: () => void;
    onReturnFocus: () => void;
};

/** Invites a person by email with their roles and teams. */
export function InviteUserDialog({
    roles,
    teams,
    joinableTeamIds,
    canInviteIntoAnyTeam,
    onClose,
    onReturnFocus,
}: Props) {
    const form = useForm({
        email: '',
        name: '',
        roles: [] as string[],
        teams: [] as number[],
        managed_teams: [] as number[],
        primary_team_id: null as number | null,
    });

    const joinableTeams = flattenTeamTree(
        buildTeamTree(
            teams.filter((team) => joinableTeamIds.includes(team.id)),
        ),
    );

    return (
        <FormDialog
            title="Invite a person"
            description="They get an email with a link to set their password. The link works once and for 7 days."
            submitLabel="Send invitation"
            isProcessing={form.processing}
            onSubmit={() =>
                form.submit(store(), {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
            onClose={onClose}
            onReturnFocus={onReturnFocus}
        >
            <FormField
                id="invite-email"
                label="Email address"
                error={form.errors.email}
            >
                <Input
                    {...controlProps('invite-email', form.errors.email)}
                    type="email"
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                    maxLength={255}
                    required
                />
            </FormField>

            <FormField
                id="invite-name"
                label="Name (optional)"
                error={form.errors.name}
            >
                <Input
                    {...controlProps('invite-name', form.errors.name)}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    maxLength={255}
                />
            </FormField>

            <RoleChecklist
                roles={roles}
                value={form.data.roles}
                onChange={(value) => form.setData('roles', value)}
                error={errorWithin(form.errors, 'roles')}
            />

            <TeamMembershipFields
                teams={joinableTeams}
                value={form.data}
                onChange={(value) =>
                    form.setData((data) => ({ ...data, ...value }))
                }
                emptyText={
                    canInviteIntoAnyTeam
                        ? 'There are no teams yet.'
                        : 'You can only invite people into your own teams, and you are not in one. They can still be invited without a team.'
                }
                error={
                    errorWithin(form.errors, 'teams') ??
                    form.errors.primary_team_id
                }
            />
        </FormDialog>
    );
}
