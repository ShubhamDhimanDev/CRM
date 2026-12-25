import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    check,
    destroy,
} from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import { edit } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAppController';
import { ConnectionFormDialog } from '@/components/integrations/connection-form-dialog';
import { ConnectionStatusBadge } from '@/components/integrations/connection-status-badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { IntegrationConnection, IntegrationProvider } from '@/types';

type Props = {
    connection: IntegrationConnection;
    /** The connection's provider; undefined when it is no longer installed. */
    provider?: IntegrationProvider;
    canManage: boolean;
};

/** A moment in the reader's own language and time zone. */
function Moment({ value }: { value: string }) {
    return (
        <time dateTime={value}>
            {new Intl.DateTimeFormat(undefined, {
                dateStyle: 'medium',
                timeStyle: 'short',
            }).format(new Date(value))}
        </time>
    );
}

/** One connection with its status, last check and, for managers, its actions. */
export function ConnectionRow({ connection, provider, canManage }: Props) {
    const [isEditing, setIsEditing] = useState(false);
    const [isDisconnecting, setIsDisconnecting] = useState(false);
    const editButton = useRef<HTMLButtonElement>(null);
    const checkForm = useForm({});
    const disconnectForm = useForm({});
    const isOpen = connection.status !== 'disconnected';
    const isSignIn = provider?.authType === 'oauth';
    const needsSignIn = ['error', 'revoked'].includes(connection.status);

    return (
        <li className="flex flex-col gap-4 rounded-lg border p-4 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 className="font-medium break-words">
                        {connection.label}
                    </h3>
                    <ConnectionStatusBadge
                        status={connection.status}
                        label={connection.statusLabel}
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    {[
                        connection.providerLabel,
                        connection.owner?.name,
                        connection.externalAccountId,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
                <p className="text-sm text-muted-foreground">
                    Last checked:{' '}
                    {connection.lastCheckedAt ? (
                        <Moment value={connection.lastCheckedAt} />
                    ) : (
                        'never'
                    )}
                </p>
                {isOpen && connection.lastError && (
                    <p className="text-sm break-words text-red-600 dark:text-red-400">
                        {connection.lastError}
                    </p>
                )}
                {!connection.isInstalled && (
                    <p className="text-sm text-muted-foreground">
                        This service is no longer installed.
                    </p>
                )}
            </div>

            {canManage && isOpen && (
                <div className="flex flex-wrap gap-2 sm:shrink-0">
                    {connection.canCheck && (
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={checkForm.processing}
                            onClick={() =>
                                checkForm.submit(check(connection.id), {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {checkForm.processing && <Spinner />}
                            Check now
                            <span className="sr-only">
                                {' '}
                                ({connection.label})
                            </span>
                        </Button>
                    )}
                    {provider?.connectsWithForm && !connection.owner && (
                        <Button
                            ref={editButton}
                            variant="outline"
                            size="sm"
                            onClick={() => setIsEditing(true)}
                        >
                            Edit
                            <span className="sr-only"> {connection.label}</span>
                        </Button>
                    )}
                    {isSignIn && !connection.owner && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href={edit(connection.provider)}>
                                {needsSignIn ? 'Connect again' : 'Settings'}
                                <span className="sr-only">
                                    {' '}
                                    ({connection.label})
                                </span>
                            </Link>
                        </Button>
                    )}
                    <Dialog
                        open={isDisconnecting}
                        onOpenChange={setIsDisconnecting}
                    >
                        <DialogTrigger asChild>
                            <Button
                                variant="ghost"
                                size="sm"
                                className="text-red-700 hover:bg-destructive/10 hover:text-red-700 dark:text-red-400 dark:hover:text-red-400"
                            >
                                Disconnect
                                <span className="sr-only">
                                    {' '}
                                    {connection.label}
                                </span>
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogTitle>
                                Disconnect {connection.label}?
                            </DialogTitle>
                            <DialogDescription>
                                Features that use {connection.providerLabel}{' '}
                                stop working and its stored keys are deleted. To
                                use it again,{' '}
                                {isSignIn
                                    ? 'sign in there again.'
                                    : 'connect it with its keys.'}
                            </DialogDescription>
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary">Cancel</Button>
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    disabled={disconnectForm.processing}
                                    onClick={() =>
                                        disconnectForm.submit(
                                            destroy(connection.id),
                                            {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setIsDisconnecting(false),
                                            },
                                        )
                                    }
                                >
                                    {disconnectForm.processing && <Spinner />}
                                    Disconnect
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </div>
            )}

            {isEditing && provider && (
                <ConnectionFormDialog
                    provider={provider}
                    connection={connection}
                    onClose={() => setIsEditing(false)}
                    onReturnFocus={() => editButton.current?.focus()}
                />
            )}
        </li>
    );
}
