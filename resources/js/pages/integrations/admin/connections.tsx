import { Head, Link } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { index } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import { edit } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAppController';
import Heading from '@/components/heading';
import { ConnectionFormDialog } from '@/components/integrations/connection-form-dialog';
import { ConnectionRow } from '@/components/integrations/connection-row';
import { Button } from '@/components/ui/button';
import { useAdminBreadcrumbs } from '@/hooks/use-admin-breadcrumbs';
import type { ConnectionsPageProps, IntegrationProvider } from '@/types';

export default function Connections({
    connections,
    providers,
    can,
}: ConnectionsPageProps) {
    useAdminBreadcrumbs('Connections', index());

    const [connecting, setConnecting] = useState<IntegrationProvider | null>(
        null,
    );
    const connectButton = useRef<HTMLButtonElement | null>(null);
    const content = useRef<HTMLDivElement>(null);
    const available = providers.filter(
        (provider) =>
            !provider.isConnected &&
            (provider.connectsWithForm || provider.authType === 'oauth'),
    );

    /** Back to the Connect button, or to the list once it is gone (connected). */
    function returnFocus() {
        if (connectButton.current?.isConnected) {
            connectButton.current.focus();
        } else {
            content.current?.focus();
        }
    }

    return (
        <>
            <Head title="Connections" />
            <Heading
                variant="small"
                title="Connections"
                description="The outside services this workspace is connected to, and whether each connection works."
            />

            <div
                ref={content}
                tabIndex={-1}
                className="space-y-10 outline-none"
            >
                {connections.data.length > 0 ? (
                    <ul className="space-y-3" aria-label="Connections">
                        {connections.data.map((connection) => (
                            <ConnectionRow
                                key={connection.id}
                                connection={connection}
                                provider={providers.find(
                                    ({ key }) => key === connection.provider,
                                )}
                                canManage={can.manage}
                            />
                        ))}
                    </ul>
                ) : (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {providers.length > 0
                            ? 'Nothing is connected yet.'
                            : 'No services can be connected yet. They appear here when they are installed.'}
                    </p>
                )}

                {connections.last_page > 1 && (
                    <nav
                        className="flex items-center justify-between gap-4"
                        aria-label="Pages of connections"
                    >
                        <p className="text-sm text-muted-foreground">
                            Page {connections.current_page} of{' '}
                            {connections.last_page}
                        </p>
                        <div className="flex gap-2">
                            {connections.prev_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={connections.prev_page_url}>
                                        Previous
                                    </Link>
                                </Button>
                            )}
                            {connections.next_page_url && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={connections.next_page_url}>
                                        Next
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </nav>
                )}

                {can.manage && available.length > 0 && (
                    <section aria-labelledby="available-services">
                        <h3
                            id="available-services"
                            className="mb-3 text-sm font-medium"
                        >
                            Available services
                        </h3>
                        <ul className="space-y-3">
                            {available.map((provider) => (
                                <li
                                    key={provider.key}
                                    className="flex flex-col gap-3 rounded-lg border p-4 sm:flex-row sm:items-start sm:justify-between"
                                >
                                    <div className="min-w-0 space-y-1">
                                        <h4 className="font-medium">
                                            {provider.label}
                                        </h4>
                                        <p className="text-sm text-muted-foreground">
                                            {provider.description}
                                        </p>
                                    </div>
                                    {provider.authType === 'oauth' ? (
                                        <Button size="sm" asChild>
                                            <Link href={edit(provider.key)}>
                                                Set up
                                                <span className="sr-only">
                                                    {' '}
                                                    {provider.label}
                                                </span>
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            size="sm"
                                            onClick={(event) => {
                                                connectButton.current =
                                                    event.currentTarget;
                                                setConnecting(provider);
                                            }}
                                        >
                                            Connect
                                            <span className="sr-only">
                                                {' '}
                                                {provider.label}
                                            </span>
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            {connecting && (
                <ConnectionFormDialog
                    provider={connecting}
                    onClose={() => setConnecting(null)}
                    onReturnFocus={returnFocus}
                />
            )}
        </>
    );
}
