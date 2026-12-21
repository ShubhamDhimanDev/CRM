import { Head } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Platform/Http/Controllers/Admin/UserController';
import { ListPagination } from '@/components/admin/list-pagination';
import { InvitationRow } from '@/components/admin/users/invitation-row';
import { InviteUserDialog } from '@/components/admin/users/invite-user-dialog';
import { UserFilters } from '@/components/admin/users/user-filters';
import { UserRow } from '@/components/admin/users/user-row';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { UsersPageProps } from '@/types';

export default function Users({
    users,
    filters,
    invitations,
    roles,
    teams,
    joinableTeamIds,
    can,
}: UsersPageProps) {
    useAdminBreadcrumbs('Users', index());

    const [isInviting, setIsInviting] = useState(false);
    const inviteButton = useRef<HTMLButtonElement>(null);
    const userList = useRef<HTMLElement>(null);
    const isFiltered =
        filters.search !== '' ||
        filters.status !== null ||
        filters.team !== null;

    return (
        <>
            <Head title="Users" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <Heading
                    variant="small"
                    title="Users"
                    description="Who can sign in, what they can do and which teams they are in."
                />
                {can.invite && (
                    <Button
                        ref={inviteButton}
                        size="sm"
                        onClick={() => setIsInviting(true)}
                    >
                        Invite a person
                    </Button>
                )}
            </div>

            {invitations && invitations.data.length > 0 && (
                <section className="space-y-3" aria-labelledby="invitations">
                    <h3 id="invitations" className="text-sm font-medium">
                        Open invitations ({invitations.total})
                    </h3>
                    <ul className="space-y-3">
                        {invitations.data.map((invitation) => (
                            <InvitationRow
                                key={invitation.id}
                                invitation={invitation}
                                teams={teams}
                                onGone={() => inviteButton.current?.focus()}
                            />
                        ))}
                    </ul>
                    <ListPagination
                        page={invitations}
                        label="Pages of invitations"
                    />
                </section>
            )}

            <section
                ref={userList}
                tabIndex={-1}
                className="space-y-3 outline-none"
                aria-labelledby="people"
            >
                <h3
                    id="people"
                    className="text-sm font-medium"
                    aria-live="polite"
                >
                    {users.total === 1 ? '1 person' : `${users.total} people`}
                </h3>
                <UserFilters filters={filters} teams={teams} />
                {users.data.length > 0 ? (
                    <ul className="space-y-3">
                        {users.data.map((user) => (
                            <UserRow
                                key={user.id}
                                user={user}
                                roles={roles}
                                teams={teams}
                                joinableTeamIds={joinableTeamIds}
                                canAddToAnyTeam={can.addToAnyTeam}
                                onGone={() => userList.current?.focus()}
                            />
                        ))}
                    </ul>
                ) : (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {isFiltered
                            ? 'Nobody matches this search.'
                            : 'There are no users yet.'}
                    </p>
                )}
                <ListPagination page={users} label="Pages of users" />
            </section>

            {isInviting && (
                <InviteUserDialog
                    roles={roles}
                    teams={teams}
                    joinableTeamIds={joinableTeamIds}
                    canInviteIntoAnyTeam={can.addToAnyTeam}
                    onClose={() => setIsInviting(false)}
                    onReturnFocus={() => inviteButton.current?.focus()}
                />
            )}
        </>
    );
}
