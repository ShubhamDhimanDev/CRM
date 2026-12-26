import { Badge } from '@/components/ui/badge';
import type { BookingStatus } from '@/types';

const badges = {
    scheduled: { label: 'Booked', variant: 'secondary' },
    completed: { label: 'Done', variant: 'default' },
    cancelled: { label: 'Cancelled', variant: 'outline' },
} as const satisfies Record<BookingStatus, object>;

export function BookingStatusBadge({ status }: { status: BookingStatus }) {
    return (
        <Badge variant={badges[status].variant}>{badges[status].label}</Badge>
    );
}
