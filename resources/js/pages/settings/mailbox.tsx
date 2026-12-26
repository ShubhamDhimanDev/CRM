import { Head, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    destroy,
    show,
} from '@/actions/App/Modules/Communications/Http/Controllers/MailboxController';
import { FormDialog } from '@/components/admin/form-dialog';
import { ListCell } from '@/components/data-table/list-cell';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import type { MailboxPageProps } from '@/types';

/** Where a user connects their own mailbox, and stops it again. */
export default function MailboxSettings({
    mailbox,
    lastAddress,
    providers,
}: MailboxPageProps) {
    const [isDisconnecting, setIsDisconnecting] = useState(false);
    const disconnectButton = useRef<HTMLButtonElement>(null);
    const content = useRef<HTMLDivElement>(null);
    const form = useForm({});
    const needsConnecting = mailbox === null || !mailbox.isWorking;

    return (
        <>
            <Head title="Mailbox" />

            <h1 className="sr-only">Mailbox</h1>

            <div ref={content} tabIndex={-1} className="space-y-8 outline-none">
                <Heading
                    variant="small"
                    title="Mailbox"
                    description="Connect your work mailbox to write to customers from the CRM and to see their answers at the contact and deal."
                />

                {mailbox && (
                    <section
                        className="space-y-3 rounded-lg border p-4 text-sm"
                        aria-label="Connected mailbox"
                    >
                        <p className="font-medium break-words">
                            {mailbox.address}
                        </p>
                        <p className="text-muted-foreground">
                            {mailbox.provider}, connected{' '}
                            <ListCell type="date" value={mailbox.connectedAt} />
                        </p>
                        <p className="text-muted-foreground">
                            {mailbox.syncedAt ? (
                                <>
                                    Last looked for new emails:{' '}
                                    <ListCell
                                        type="date"
                                        value={mailbox.syncedAt}
                                    />
                                </>
                            ) : (
                                'The first look for new emails is on its way.'
                            )}
                        </p>
                        {!mailbox.isWorking && (
                            <p className="text-red-700 dark:text-red-400">
                                The connection does not work at the moment. Try
                                connecting again, or ask your administrator.
                            </p>
                        )}
                        <Button
                            ref={disconnectButton}
                            variant="outline"
                            size="sm"
                            onClick={() => setIsDisconnecting(true)}
                        >
                            Disconnect
                        </Button>
                    </section>
                )}

                {needsConnecting && (
                    <section className="space-y-4 text-sm">
                        <h3 className="font-medium">What the CRM does</h3>
                        <ul className="list-disc space-y-2 pl-5">
                            <li>
                                It looks at the sender and recipients of each
                                new email. Emails from before you connect are
                                not read.
                            </li>
                            <li>
                                Only emails with a contact of the CRM are kept,
                                also those you write in your mailbox itself. Of
                                all others nothing is stored.
                            </li>
                            <li>
                                Everybody who can see the contact or deal can
                                read these emails. You can make a conversation
                                private.
                            </li>
                            <li>
                                It sends the emails you write in the CRM. It
                                does not change or delete anything in your
                                mailbox.
                            </li>
                        </ul>

                        {lastAddress && mailbox === null && (
                            <p className="text-muted-foreground">
                                {lastAddress} was connected before. Its emails
                                in the CRM are kept.
                            </p>
                        )}

                        {providers.length > 0 ? (
                            <div className="flex flex-wrap gap-2">
                                {providers.map((provider) => (
                                    <Button key={provider.key} asChild>
                                        {/* Leaves the CRM for the provider's own page. */}
                                        <a href={provider.connectUrl}>
                                            {mailbox
                                                ? 'Connect again'
                                                : `Connect ${provider.label}`}
                                        </a>
                                    </Button>
                                ))}
                            </div>
                        ) : (
                            <p className="rounded-lg border border-dashed p-6 text-center text-muted-foreground">
                                Mailboxes cannot be connected yet. Your
                                administrator sets this up under Admin,
                                Connections.
                            </p>
                        )}
                    </section>
                )}
            </div>

            {isDisconnecting && (
                <FormDialog
                    title="Disconnect your mailbox?"
                    description="The CRM stops reading it, and you can no longer write emails here. Emails already in the CRM stay; files attached to them can no longer be opened."
                    submitLabel="Disconnect"
                    isDestructive
                    isProcessing={form.processing}
                    onSubmit={() =>
                        form.submit(destroy(), {
                            preserveScroll: true,
                            onSuccess: () => setIsDisconnecting(false),
                        })
                    }
                    onClose={() => setIsDisconnecting(false)}
                    onReturnFocus={() =>
                        (disconnectButton.current ?? content.current)?.focus()
                    }
                />
            )}
        </>
    );
}

MailboxSettings.layout = {
    breadcrumbs: [{ title: 'Mailbox', href: show() }],
};
