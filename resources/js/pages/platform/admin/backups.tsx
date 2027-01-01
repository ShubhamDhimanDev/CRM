import { Form, Head, router, usePoll } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useEffect, useId, useState } from 'react';
import {
    index,
    store,
    update,
} from '@/actions/App/Modules/Platform/Http/Controllers/Admin/BackupController';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { BackupRow, BackupsPageProps, BackupStatus } from '@/types';

const POLL_MILLISECONDS = 5000;

/** The backups on the server (TASK-0200). They are never downloaded here. */
export default function Backups({
    backups,
    status,
    timezone,
    locale,
}: BackupsPageProps) {
    useAdminBreadcrumbs('Backups', index());

    const { start, stop } = usePoll(
        POLL_MILLISECONDS,
        { only: ['backups', 'status'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (status.isRequested) {
            start();
        }

        return stop;
    }, [status.isRequested, start, stop]);

    const dateTime = new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timezone,
    });
    const time = new Intl.DateTimeFormat(locale, {
        timeStyle: 'short',
        timeZone: timezone,
    });

    return (
        <>
            <Head title="Backups" />
            <Heading
                variant="small"
                title="Backups"
                description="Copies of the database, the uploaded files and the settings of the server."
            />

            <Warnings status={status} dateTime={dateTime} />

            <div className="flex flex-wrap items-center justify-between gap-4">
                <p className="max-w-prose text-sm text-muted-foreground">
                    {status.dailyTime === null
                        ? 'The daily backup is switched off.'
                        : `Made every day at ${time.format(new Date(status.dailyTime))}.`}{' '}
                    Going back to a backup is done on the server.
                </p>

                <Form {...store.form()} options={{ preserveScroll: true }}>
                    {({ processing }) => (
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                status.isRequested ||
                                !status.isSupported
                            }
                        >
                            {status.isRequested && <Spinner />}
                            {status.isRequested
                                ? 'Starts within a minute'
                                : 'Back up now'}
                        </Button>
                    )}
                </Form>
            </div>

            <PlaceChoice status={status} />

            {backups.length === 0 ? (
                <EmptyState
                    title="No backups yet"
                    description="The first one appears here after the next daily run, or when you make one now."
                />
            ) : (
                <ul className="space-y-2" aria-label="Backups">
                    {backups.map((backup) => (
                        <BackupItem
                            key={backup.name}
                            backup={backup}
                            createdAt={dateTime.format(
                                new Date(backup.createdAt),
                            )}
                            locale={locale}
                        />
                    ))}
                </ul>
            )}
        </>
    );
}

/** S3 is optional: the backups always stay here, and can also go there. */
function PlaceChoice({ status }: { status: BackupStatus }) {
    const [isSaving, setIsSaving] = useState(false);
    const isLocked = status.isPlaceFixed || !status.canLeaveServer;

    const choose = (copyOffServer: boolean) =>
        router.put(
            update(),
            { copy_off_server: copyOffServer },
            {
                preserveScroll: true,
                onStart: () => setIsSaving(true),
                onFinish: () => setIsSaving(false),
            },
        );

    return (
        <fieldset className="space-y-3 rounded-md border bg-card p-4 text-sm">
            <legend className="sr-only">Where backups are kept</legend>
            <p className="font-medium" aria-hidden="true">
                Where backups are kept
            </p>
            <PlaceOption
                label="On this server only"
                help="Lost if the server is lost."
                checked={!status.leavesServer}
                disabled={isSaving || isLocked}
                onChoose={() => choose(false)}
            />
            <PlaceOption
                label="On this server and in Amazon S3"
                help={
                    status.isPlaceFixed
                        ? 'The settings of the server send the copies to a storage of their own.'
                        : status.canLeaveServer
                          ? 'Encrypted backups are also copied there.'
                          : 'Optional. Connect Amazon S3 under Connections to choose this.'
                }
                checked={status.leavesServer}
                disabled={isSaving || isLocked}
                onChoose={() => choose(true)}
            />
        </fieldset>
    );
}

function PlaceOption({
    label,
    help,
    checked,
    disabled,
    onChoose,
}: {
    label: string;
    help: string;
    checked: boolean;
    disabled: boolean;
    onChoose: () => void;
}) {
    const id = useId();

    return (
        <div className="flex items-start gap-3">
            <input
                type="radio"
                id={id}
                name="place"
                className="mt-0.5 size-4 accent-primary"
                checked={checked}
                disabled={disabled}
                aria-describedby={`${id}-help`}
                onChange={onChoose}
            />
            <div>
                <label htmlFor={id}>{label}</label>
                <p id={`${id}-help`} className="text-muted-foreground">
                    {help}
                </p>
            </div>
        </div>
    );
}

function BackupItem({
    backup,
    createdAt,
    locale,
}: {
    backup: BackupRow;
    createdAt: string;
    locale: string;
}) {
    const details = [
        backup.reason,
        megabytes(backup.size, locale),
        backup.version && `CRM ${backup.version}`,
    ].filter(Boolean);

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 rounded-md border bg-card px-4 py-3 text-sm">
            <div className="min-w-0">
                <p className="font-medium">{createdAt}</p>
                <p className="text-muted-foreground">{details.join(' · ')}</p>
                <p className="font-mono text-xs break-all text-muted-foreground">
                    {backup.name}
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                {backup.isEncrypted !== null && (
                    <Badge variant="outline">
                        {backup.isEncrypted ? 'Encrypted' : 'Not encrypted'}
                    </Badge>
                )}
                {backup.isCopiedOffServer && (
                    <Badge variant="outline">Copied off the server</Badge>
                )}
            </div>
        </li>
    );
}

function Warnings({
    status,
    dateTime,
}: {
    status: BackupStatus;
    dateTime: Intl.DateTimeFormat;
}) {
    if (!status.isSupported) {
        return (
            <Warning title="This database cannot be backed up">
                Backups need MySQL or MariaDB.
            </Warning>
        );
    }

    return (
        <>
            {status.lastFailure !== null && (
                <Warning title="The last backup did not go well">
                    {dateTime.format(new Date(status.lastFailure.at))}:{' '}
                    {status.lastFailure.message}
                </Warning>
            )}
            {status.isLate && (
                <Warning title="The daily backup is late">
                    Check that the scheduler of the server is running.
                </Warning>
            )}
            {!status.hasPassword && (
                <Warning title="Backups are not encrypted">
                    Set BACKUP_PASSWORD on the server, and keep the password
                    somewhere else too.
                </Warning>
            )}
        </>
    );
}

function Warning({
    title,
    children,
}: {
    title: string;
    children: React.ReactNode;
}) {
    return (
        <Alert>
            <TriangleAlert />
            <AlertTitle>{title}</AlertTitle>
            <AlertDescription>
                <p>{children}</p>
            </AlertDescription>
        </Alert>
    );
}

function megabytes(bytes: number, locale: string): string {
    return new Intl.NumberFormat(locale, {
        style: 'unit',
        unit: 'megabyte',
        maximumFractionDigits: 1,
    }).format(bytes / 1024 ** 2);
}
