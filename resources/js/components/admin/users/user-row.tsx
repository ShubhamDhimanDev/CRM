import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    deactivate,
    reactivate,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import { UserRolesDialog } from '@/components/admin/users/user-roles-dialog';
import { UserTeamsDialog } from '@/components/admin/users/user-teams-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { fieldError } from '@/lib/form-errors';
import type { AssignableRole, TeamSummary, UserSummary } from '@/types';

type Props = {
    user: UserSummary;
    roles: AssignableRole[];
    teams: TeamSummary[];
    /** Active teams the user may add people to. */
    joinableTeamIds: number[];
    canAddToAnyTeam: boolean;
    /** Moves the focus to the list when the row is gone after a change. */
    onGone: () => void;
};

/** One user with their roles and teams, and the changes allowed to them. */
export function UserRow({
    user,
    roles,
    teams,
    joinableTeamIds,
    canAddToAnyTeam,
    onGone,
}: Props) {
    const [dialog, setDialog] = useState<
        'roles' | 'teams' | 'deactivate' | null
    >(null);
    const menuButton = useRef<HTMLButtonElement>(null);
    const statusForm = useForm({});
    const statusError = fieldError(statusForm.errors, 'user');

    const dialogProps = {
        onClose: () => setDialog(null),
        onReturnFocus: () =>
            menuButton.current ? menuButton.current.focus() : onGone(),
    };

    const actions: RowAction[] = [];

    if (user.can.updateRoles) {
        actions.push({
            label: 'Change roles',
            onSelect: () => setDialog('roles'),
        });
    }

    if (user.can.updateTeams) {
        actions.push({
            label: 'Change teams',
            onSelect: () => setDialog('teams'),
        });
    }

    if (user.can.updateStatus && user.isActive) {
        actions.push({
            label: 'Deactivate',
            onSelect: () => {
                statusForm.clearErrors();
                setDialog('deactivate');
            },
            isDestructive: true,
        });
    }

    if (user.can.updateStatus && !user.isActive) {
        actions.push({
            label: 'Reactivate',
            onSelect: () =>
                statusForm.submit(reactivate(user.id), {
                    preserveScroll: true,
                    // A status filter can drop the row, with its focus.
                    onSuccess: () =>
                        setTimeout(() => {
                            if (!menuButton.current) {
                                onGone();
                            }
                        }),
                }),
        });
    }

    const teamNames = user.teams.flatMap(({ id, isManager }) => {
        const team = teams.find((candidate) => candidate.id === id);

        if (!team) {
            return [];
        }

        const notes = [
            ...(user.primaryTeamId === id && user.teams.length > 1
                ? ['primary']
                : []),
            ...(isManager ? ['manager'] : []),
        ];

        return [
            notes.length > 0 ? `${team.name} (${notes.join(', ')})` : team.name,
        ];
    });

    return (
        <li className="flex items-start justify-between gap-3 rounded-lg border p-4">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h4 className="font-medium break-words">{user.name}</h4>
                    {user.isSelf && <Badge variant="secondary">You</Badge>}
                    {!user.isActive && (
                        <Badge variant="outline">Deactivated</Badge>
                    )}
                </div>
                <p className="text-sm break-all text-muted-foreground">
                    {user.email}
                </p>
                <dl className="space-y-1 text-sm">
                    <div className="flex flex-wrap gap-x-1.5">
                        <dt className="text-muted-foreground">Roles:</dt>
                        <dd>
                            {user.roles.map(({ label }) => label).join(', ') ||
                                'none, so no access'}
                        </dd>
                    </div>
                    <div className="flex flex-wrap gap-x-1.5">
                        <dt className="text-muted-foreground">Teams:</dt>
                        <dd>{teamNames.join(', ') || 'none'}</dd>
                    </div>
                </dl>
                {user.blockedReason && (
                    <p className="text-sm text-muted-foreground">
                        {user.blockedReason}
                    </p>
                )}
                {dialog !== 'deactivate' && (
                    <InputError role="alert" message={statusError} />
                )}
            </div>

            <RowActions
                label={`Actions for ${user.name}`}
                actions={actions}
                triggerRef={menuButton}
            />

            {dialog === 'roles' && (
                <UserRolesDialog user={user} roles={roles} {...dialogProps} />
            )}
            {dialog === 'teams' && (
                <UserTeamsDialog
                    user={user}
                    teams={teams}
                    joinableTeamIds={joinableTeamIds}
                    canAddToAnyTeam={canAddToAnyTeam}
                    {...dialogProps}
                />
            )}
            {dialog === 'deactivate' && (
                <FormDialog
                    title={`Deactivate ${user.name}?`}
                    description="They are signed out and cannot sign in until you reactivate them. Their records, roles and teams are kept."
                    submitLabel="Deactivate"
                    isDestructive
                    isProcessing={statusForm.processing}
                    error={statusError}
                    onSubmit={() =>
                        statusForm.submit(deactivate(user.id), {
                            preserveScroll: true,
                            onSuccess: () => setDialog(null),
                        })
                    }
                    {...dialogProps}
                />
            )}
        </li>
    );
}
