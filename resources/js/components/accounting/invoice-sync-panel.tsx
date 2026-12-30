import { Form } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import SyncController from '@/actions/App/Modules/Accounting/Http/Controllers/SyncController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type InvoiceSyncPanelProps = {
    /** The name of the product, such as Xero. */
    system: string;
    status: 'waiting' | 'synced' | 'attention' | 'failed';
    statusLabel: string;
    message: string | null;
    syncedAt: string | null;
    /** The invoice there; null before it was sent. */
    url: string | null;
    canRetry: boolean;
};

const BADGES = {
    waiting: 'secondary',
    synced: 'secondary',
    attention: 'outline',
    failed: 'destructive',
} as const;

/** Where this invoice is in the books (DES-0035). */
export function InvoiceSyncPanel({
    system,
    status,
    statusLabel,
    message,
    syncedAt,
    url,
    canRetry,
}: InvoiceSyncPanelProps) {
    return (
        <div className="space-y-3 text-sm">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium">{system}</span>
                <Badge variant={BADGES[status]}>{statusLabel}</Badge>
            </div>
            {message && <p className="break-words">{message}</p>}
            {syncedAt && (
                <p className="text-muted-foreground">
                    {`Last sent on ${new Date(syncedAt).toLocaleString()}`}
                </p>
            )}
            {(url || canRetry) && (
                <div className="flex flex-wrap gap-2">
                    {url && (
                        <Button variant="outline" size="sm" asChild>
                            <a href={url} target="_blank" rel="noreferrer">
                                {`Open in ${system}`}
                                <ExternalLink aria-hidden="true" />
                                <span className="sr-only">
                                    (opens in a new tab)
                                </span>
                            </a>
                        </Button>
                    )}
                    {canRetry && (
                        <Form
                            action={SyncController()}
                            options={{ preserveScroll: true }}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Try again
                                </Button>
                            )}
                        </Form>
                    )}
                </div>
            )}
        </div>
    );
}
