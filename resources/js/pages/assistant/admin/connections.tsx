import { Head, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import {
    destroy,
    index,
} from '@/actions/App/Modules/Assistant/Http/Controllers/Admin/ConnectionController';
import { FormDialog } from '@/components/admin/form-dialog';
import { CopyText } from '@/components/copy-text';
import { ListCell } from '@/components/data-table/list-cell';
import { EmptyState } from '@/components/empty-state';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { AssistantConnection } from '@/types';

type Props = { serverUrl: string; connections: AssistantConnection[] };

/** How to connect Claude to the admin panel, and the user's own connections. */
export default function Connections({ serverUrl, connections }: Props) {
    const [leaving, setLeaving] = useState<AssistantConnection | null>(null);
    const list = useRef<HTMLElement>(null);
    const form = useForm({});

    useAdminBreadcrumbs('Claude', index());

    return (
        <>
            <Head title="Claude" />

            <div className="space-y-8">
                <Heading
                    variant="small"
                    title="Claude"
                    description="Ask Claude to read and change these settings for you. It can do what you may do yourself, and the audit log shows its changes under your name."
                />

                <section className="space-y-4 text-sm">
                    <h3 className="font-medium">Connect</h3>
                    <CopyText
                        label="Server address"
                        description="Claude needs to reach this address over the internet, with HTTPS."
                        text={serverUrl}
                    />
                    <ol className="list-decimal space-y-2 pl-5">
                        <li>
                            In Claude, open Connectors, choose Add, then Add
                            custom connector. In a Team or Enterprise plan, an
                            owner does this in the organization settings.
                        </li>
                        <li>
                            Enter the address above. As sign-in method, choose
                            OAuth with automatic registration.
                        </li>
                        <li>
                            Choose Connect, sign in to the CRM and allow the
                            connection.
                        </li>
                    </ol>
                </section>

                <section
                    ref={list}
                    tabIndex={-1}
                    className="space-y-4 text-sm outline-none"
                    aria-labelledby="your-connections"
                >
                    <h3 id="your-connections" className="font-medium">
                        Your connections
                    </h3>
                    {connections.length === 0 ? (
                        <EmptyState
                            title="Not connected yet"
                            description="A connection shows here after you allowed it."
                        />
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {connections.map((connection) => (
                                <li
                                    key={connection.id}
                                    className="flex items-center justify-between gap-4 p-4"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <p className="font-medium break-words">
                                            {connection.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            Connected{' '}
                                            <ListCell
                                                type="date"
                                                value={connection.connectedAt}
                                            />
                                            , last active around{' '}
                                            <ListCell
                                                type="date"
                                                value={connection.renewedAt}
                                            />
                                        </p>
                                    </div>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setLeaving(connection)}
                                    >
                                        Disconnect
                                        <span className="sr-only">
                                            {' '}
                                            {connection.name}
                                        </span>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            {leaving && (
                <FormDialog
                    title={`Disconnect ${leaving.name}?`}
                    description="It can no longer read or change anything here. You can connect it again at any time."
                    submitLabel="Disconnect"
                    isDestructive
                    isProcessing={form.processing}
                    onSubmit={() =>
                        form.submit(destroy(leaving.id), {
                            preserveScroll: true,
                            onSuccess: () => setLeaving(null),
                        })
                    }
                    onClose={() => setLeaving(null)}
                    onReturnFocus={() => list.current?.focus()}
                />
            )}
        </>
    );
}
