import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    destroy,
    resend,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/InvitationController';
import { FormDialog } from '@/components/admin/form-dialog';
import { RowActions } from '@/components/admin/row-actions';
import type { RowAction } from '@/components/admin/row-actions';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import type { OpenInvitation, TeamSummary } from '@/types';

type Props = {
    invitation: OpenInvitation;
    teams: TeamSummary[];
    /** Moves the focus elsewhere once the revoked row is gone. */
    onGone: () => void;
};

/** The first server error, whichever field it is about. */
function firstError(errors: object): string | undefined {
    return Object.values(errors as Record<string, string | undefined>)[0];
}

/** One invitation that is not accepted yet, to resend or revoke. */
export function InvitationRow({ invitation, teams, onGone }: Props) {
    const [isRevoking, setIsRevoking] = useState(false);
    const menuButton = useRef<HTMLButtonElement>(null);
    const resendForm = useForm({});
    const revokeForm = useForm({});

    const teamNames = teams
        .filter(({ id }) => invitation.teamIds.includes(id))
        .map(({ name }) => name)
        .join(', ');
    const expiry = new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(invitation.expiresAt));

    const actions: RowAction[] = [];

    if (invitation.canResend) {
        actions.push({
            label: 'Send again',
            onSelect: () =>
                resendForm.submit(resend(invitation.id), {
                    preserveScroll: true,
                }),
        });
    }

    if (invitation.canRevoke) {
        actions.push({
            label: 'Revoke',
            onSelect: () => setIsRevoking(true),
            isDestructive: true,
        });
    }

    return (
        <li className="flex items-start justify-between gap-3 rounded-lg border p-4">
            <div className="min-w-0 space-y-1 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                    <h4 className="text-base font-medium break-all">
                        {invitation.email}
                    </h4>
                    {invitation.isExpired && (
                        <Badge variant="outline">Expired</Badge>
                    )}
                </div>
                {invitation.name && (
                    <p className="break-words">{invitation.name}</p>
                )}
                <p>
                    {invitation.roles.map(({ label }) => label).join(', ') ||
                        'No role'}
                    {teamNames && ` in ${teamNames}`}
                </p>
                <p className="text-muted-foreground">
                    Invited by {invitation.inviterName}.{' '}
                    {invitation.isExpired
                        ? `The link expired on ${expiry}. Send it again for a new one.`
                        : `The link works until ${expiry}.`}
                </p>
                <InputError
                    role="alert"
                    message={firstError(resendForm.errors)}
                />
            </div>

            <RowActions
                label={`Actions for the invitation to ${invitation.email}`}
                actions={actions}
                triggerRef={menuButton}
            />

            {isRevoking && (
                <FormDialog
                    title="Revoke this invitation?"
                    description={`The link sent to ${invitation.email} stops working. You can invite them again later.`}
                    submitLabel="Revoke"
                    isDestructive
                    isProcessing={revokeForm.processing}
                    error={firstError(revokeForm.errors)}
                    onSubmit={() =>
                        revokeForm.submit(destroy(invitation.id), {
                            preserveScroll: true,
                            onSuccess: () => setIsRevoking(false),
                        })
                    }
                    onClose={() => setIsRevoking(false)}
                    onReturnFocus={() =>
                        menuButton.current
                            ? menuButton.current.focus()
                            : onGone()
                    }
                />
            )}
        </li>
    );
}
