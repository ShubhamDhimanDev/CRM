import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { index } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ConnectionController';
import { edit } from '@/actions/App/Modules/Integrations/Http/Controllers/Admin/ProviderAppController';
import { redirect } from '@/actions/App/Modules/Integrations/Http/Controllers/OAuthController';
import { CopyText } from '@/components/copy-text';
import Heading from '@/components/heading';
import { ConnectionStatusBadge } from '@/components/integrations/connection-status-badge';
import { ProviderAppForm } from '@/components/integrations/provider-app-form';
import { Button } from '@/components/ui/button';
import { index as adminIndex } from '@/routes/admin';
import type { BreadcrumbItem, ProviderSetupPageProps } from '@/types';

/**
 * Sets up a provider that is connected by signing in, such as Meta: what to
 * do in the client's own app there, its details, and the sign-in.
 */
export default function ProviderSetup({
    provider,
    steps,
    fields,
    redirectUri,
    webhookUrl,
    canConnect,
    connectedUsers,
    connection,
}: ProviderSetupPageProps) {
    const title = `Set up ${provider.label}`;

    setLayoutProps<{ breadcrumbs: BreadcrumbItem[] }>({
        breadcrumbs: [
            { title: 'Admin', href: adminIndex() },
            { title: 'Connections', href: index() },
            { title, href: edit(provider.key) },
        ],
    });

    return (
        <>
            <Head title={title} />
            <div className="space-y-4">
                <Button variant="ghost" size="sm" className="-ml-3" asChild>
                    <Link href={index()}>
                        <ArrowLeft aria-hidden="true" />
                        All connections
                    </Link>
                </Button>
                <Heading
                    variant="small"
                    title={title}
                    description={provider.description}
                />
            </div>

            <section className="space-y-4" aria-labelledby="setup-steps">
                <h3 id="setup-steps" className="font-medium">
                    What to do
                </h3>
                <ol className="list-decimal space-y-2 pl-5 text-sm">
                    {steps.map((step) => (
                        <li key={step}>{step}</li>
                    ))}
                </ol>
                <CopyText
                    label="Sign-in address"
                    description={`${provider.label} sends you back here after the sign-in.`}
                    text={redirectUri}
                />
                {webhookUrl && (
                    <CopyText
                        label="Webhook address"
                        description={`${provider.label} tells the CRM about new leads here.`}
                        text={webhookUrl}
                    />
                )}
            </section>

            <section className="space-y-4" aria-labelledby="setup-app">
                <h3 id="setup-app" className="font-medium">
                    App details
                </h3>
                <ProviderAppForm provider={provider.key} fields={fields} />
            </section>

            <section
                className="flex flex-col gap-4 rounded-lg border p-4 sm:flex-row sm:items-start sm:justify-between"
                aria-labelledby="setup-connection"
            >
                <div className="min-w-0 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h3
                            id="setup-connection"
                            className="font-medium break-words"
                        >
                            {connectedUsers === null
                                ? (connection?.label ?? 'Connection')
                                : 'Connected users'}
                        </h3>
                        {connection && (
                            <ConnectionStatusBadge
                                status={connection.status}
                                label={connection.statusLabel}
                            />
                        )}
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {connectedUsers === null
                            ? connectionText(
                                  provider.label,
                                  canConnect,
                                  connection,
                              )
                            : usersText(canConnect, connectedUsers)}
                    </p>
                </div>
                {canConnect && connectedUsers === null && (
                    <Button
                        variant={connection ? 'outline' : 'default'}
                        asChild
                    >
                        {/* Leaves the CRM for the provider's own page. */}
                        <a href={redirect.url(provider.key)}>
                            {connection
                                ? 'Connect again'
                                : `Connect ${provider.label}`}
                        </a>
                    </Button>
                )}
            </section>
        </>
    );
}

/** For a provider each user connects for themselves, such as a mailbox. */
function usersText(canConnect: boolean, connectedUsers: number): string {
    if (!canConnect) {
        return 'Save the app details first.';
    }

    const count =
        connectedUsers === 1
            ? '1 user is connected.'
            : `${connectedUsers} users are connected.`;

    return `${count} Each user connects their own under Settings, Mailbox.`;
}

function connectionText(
    label: string,
    canConnect: boolean,
    connection: ProviderSetupPageProps['connection'],
): string {
    if (!canConnect) {
        return 'Save the app details first.';
    }

    return connection
        ? `Connect again to renew the sign-in or to choose another page.`
        : `You sign in at ${label} and come back to choose what to connect.`;
}
