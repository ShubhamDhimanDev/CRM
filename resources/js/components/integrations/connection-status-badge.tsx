import { Badge } from '@/components/ui/badge';
import type { ConnectionStatus } from '@/types';

const VARIANTS: Record<
    ConnectionStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    pending: 'secondary',
    active: 'default',
    error: 'destructive',
    revoked: 'destructive',
    disconnected: 'outline',
};

/** The status of a connection; the label comes from the server. */
export function ConnectionStatusBadge({
    status,
    label,
}: {
    status: ConnectionStatus;
    label: string;
}) {
    return <Badge variant={VARIANTS[status]}>{label}</Badge>;
}
